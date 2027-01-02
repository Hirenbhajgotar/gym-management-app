<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Services\Support\TemplateVariableHelper;
use App\Services\WhatsAppVariableResolver;
use App\Support\TemplateVariableMap;

/**
 * Shared normalization entry point for WhatsApp template content.
 *
 * Admin and SuperAdmin forms and the template service all write through this
 * class so header modality, header text, body variables, and the canonical
 * header/body Variable map stay consistent.
 */
final class TemplateContentNormalizer
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $rawBody = is_string($data['body'] ?? null) ? $data['body'] : '';
        $rawVariablePlaceholder = is_array($data['variable_placeholder'] ?? null) ? $data['variable_placeholder'] : [];
        $headerInputPlaceholder = TemplateVariableMap::header($rawVariablePlaceholder);
        $variablePlaceholder = TemplateVariableMap::body($rawVariablePlaceholder);

        $densifiedBody = TemplateVariableEditor::densify($rawBody, $variablePlaceholder);
        $body = $densifiedBody['text'];
        $variablePlaceholder = $densifiedBody['map'];
        $data['body'] = $body;

        $uniqueNumbers = TemplateVariableEditor::tokenNumbers($body);
        $data['variable_count'] = count($uniqueNumbers);

        $defaultData = TemplateVariableHelper::getDefaultVariableData();
        $sources = WhatsAppVariableResolver::getAvailableDataSources();
        $normalizedPlaceholder = [];
        $variables = [];

        foreach ($uniqueNumbers as $num) {
            $existing = $variablePlaceholder[$num] ?? [];

            if (is_array($existing) && isset($existing[0]) && is_array($existing[0])) {
                $existing = $existing[0];
            }

            if (! is_array($existing)) {
                $existing = [];
            }

            /** @var array<string, mixed> $defaults */
            $defaults = $defaultData[$num] ?? [
                'placeholder' => 'Variable ' . $num,
                'name' => 'variable_' . $num,
                'example' => 'Example ' . $num,
                'type' => 'text',
                'source' => 'custom',
            ];

            $placeholderData = self::mergePlaceholderData($existing, $defaults, $sources);

            $normalizedPlaceholder[$num] = [
                'variable' => '{{' . $num . '}}',
                ...$placeholderData,
            ];

            $variables[] = [
                'name' => $placeholderData['name'],
                'format' => $placeholderData['type'],
                'example' => $placeholderData['example'],
            ];
        }

        $headerType = self::normalizeModality($data['header_type'] ?? null);
        $headerText = self::normalizeHeaderText($data['header_text'] ?? null, $headerType);
        $headerPlaceholder = self::normalizeHeaderPlaceholder($headerInputPlaceholder, $headerType, $headerText);
        $media = self::normalizeMedia(
            $headerType,
            $data['media_path'] ?? null,
            $data['media_filename'] ?? null,
            $data['media_mime'] ?? null,
            $data['media_size'] ?? null,
        );

        $data['header_type'] = $headerType;
        $data['header_text'] = $headerText;
        $data['media_path'] = $media['media_path'];
        $data['media_filename'] = $media['media_filename'];
        $data['media_mime'] = $media['media_mime'];
        $data['media_size'] = $media['media_size'];
        $data['footer'] = self::normalizeFooter($data['footer'] ?? null);
        $data['variable_placeholder'] = [
            'header' => $headerPlaceholder,
            'body' => $normalizedPlaceholder,
        ];
        $data['variables'] = $variables;

        return $data;
    }

    /**
     * Normalize only the header fields and keep the canonical Variable map
     * wrapper around the supplied body map.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeHeader(array $data): array
    {
        $rawVariablePlaceholder = is_array($data['variable_placeholder'] ?? null) ? $data['variable_placeholder'] : [];
        $headerInputPlaceholder = TemplateVariableMap::header($rawVariablePlaceholder);
        $bodyPlaceholder = TemplateVariableMap::body($rawVariablePlaceholder);

        $headerType = self::normalizeModality($data['header_type'] ?? null);
        $headerText = self::normalizeHeaderText($data['header_text'] ?? null, $headerType);
        $headerPlaceholder = self::normalizeHeaderPlaceholder($headerInputPlaceholder, $headerType, $headerText);
        $media = self::normalizeMedia(
            $headerType,
            $data['media_path'] ?? null,
            $data['media_filename'] ?? null,
            $data['media_mime'] ?? null,
            $data['media_size'] ?? null,
        );

        $data['header_type'] = $headerType;
        $data['header_text'] = $headerText;
        $data['media_path'] = $media['media_path'];
        $data['media_filename'] = $media['media_filename'];
        $data['media_mime'] = $media['media_mime'];
        $data['media_size'] = $media['media_size'];
        $data['variable_placeholder'] = [
            'header' => $headerPlaceholder,
            'body' => $bodyPlaceholder,
        ];

        return $data;
    }

    /**
     * Enforce the conditional media rules for the selected Header modality:
     * media is required for image/document and cleared for none/text.
     *
     * @return array{media_path: ?string, media_filename: ?string, media_mime: ?string, media_size: ?int}
     */
    public static function normalizeMedia(
        mixed $headerType,
        mixed $mediaPath,
        mixed $mediaFilename,
        mixed $mediaMime,
        mixed $mediaSize,
    ): array {
        $modality = self::normalizeModality($headerType);

        if (! TemplateMediaStorage::isMediaModality($modality)) {
            return [
                'media_path' => null,
                'media_filename' => null,
                'media_mime' => null,
                'media_size' => null,
            ];
        }

        $path = self::trimmedString($mediaPath);
        $filename = self::trimmedString($mediaFilename);
        $mime = self::trimmedString($mediaMime);
        $size = is_numeric($mediaSize) ? (int) $mediaSize : null;

        if ($path !== null) {
            $stored = TemplateMediaStorage::metadataForPath($path, $filename);

            if ($stored['exists']) {
                $filename ??= $stored['media_filename'];
                $mime = $stored['media_mime'] ?? $mime;
                $size = $stored['media_size'] ?? $size;
            }
        }

        if ($filename === null && $path !== null) {
            $filename = basename($path);
        }

        return [
            'media_path' => $path,
            'media_filename' => $filename,
            'media_mime' => $mime !== null ? strtolower($mime) : null,
            'media_size' => $size,
        ];
    }

    /**
     * Merge submitted form Variable map fields over the stored map so keys the
     * form does not render (such as Admin variable names or SuperAdmin data
     * sources) survive dense renumbering on edit.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mergeStoredVariableMap(array $data, mixed $storedPlaceholder): array
    {
        if (! is_array($data['variable_placeholder'] ?? null) && ! is_array($storedPlaceholder)) {
            return $data;
        }

        $incoming = is_array($data['variable_placeholder'] ?? null) ? $data['variable_placeholder'] : [];
        $stored = is_array($storedPlaceholder) ? $storedPlaceholder : [];
        $storedBody = TemplateVariableMap::body($stored);
        $mergedBody = $storedBody;

        foreach (TemplateVariableMap::body($incoming) as $num => $entry) {
            if (is_array($entry) && isset($entry[0]) && is_array($entry[0])) {
                $entry = $entry[0];
            }

            if (! is_array($entry)) {
                continue;
            }

            $base = $mergedBody[$num] ?? [];

            if (! is_array($base)) {
                $base = [];
            }

            foreach ($entry as $key => $value) {
                if (is_scalar($value) || $value === null) {
                    $base[$key] = $value;
                }
            }

            $mergedBody[$num] = $base;
        }

        $incomingHeader = TemplateVariableMap::header($incoming);
        $header = $incomingHeader !== [] ? $incomingHeader : TemplateVariableMap::header($stored);

        $data['variable_placeholder'] = [
            'header' => $header,
            'body' => $mergedBody,
        ];

        return $data;
    }

    public static function normalizeModality(mixed $value): string
    {
        if ($value instanceof WhatsAppTemplateHeaderTypeEnum) {
            return $value->value;
        }

        if ($value === null) {
            return WhatsAppTemplateHeaderTypeEnum::NONE->value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? WhatsAppTemplateHeaderTypeEnum::NONE->value : $trimmed;
        }

        return is_scalar($value)
            ? (string) $value
            : 'invalid';
    }

    public static function normalizeFooter(mixed $footer): ?string
    {
        if (! is_string($footer) || trim($footer) === '') {
            return null;
        }

        return $footer;
    }

    private static function trimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function normalizeHeaderText(mixed $headerText, string $headerType): ?string
    {
        if ($headerType !== WhatsAppTemplateHeaderTypeEnum::TEXT->value) {
            return null;
        }

        return is_string($headerText) ? $headerText : null;
    }

    /**
     * @param  array<array-key, mixed>  $existingHeader
     * @return array<int|string, array<string, string>>
     */
    private static function normalizeHeaderPlaceholder(array $existingHeader, string $headerType, ?string $headerText): array
    {
        if (
            $headerType !== WhatsAppTemplateHeaderTypeEnum::TEXT->value
            || $headerText === null
            || preg_match('/\{\{1\}\}/', $headerText) !== 1
        ) {
            return [];
        }

        $existing = $existingHeader[1] ?? $existingHeader['1'] ?? [];

        if (is_array($existing) && isset($existing[0]) && is_array($existing[0])) {
            $existing = $existing[0];
        }

        if (! is_array($existing)) {
            $existing = [];
        }

        /** @var array<string, mixed> $defaults */
        $defaults = TemplateVariableHelper::getDefaultVariableData()['1'] ?? [
            'placeholder' => 'Member Name',
            'name' => 'member_name',
            'example' => 'John Doe',
            'type' => 'text',
            'source' => 'member.name',
        ];

        $placeholderData = self::mergePlaceholderData(
            $existing,
            $defaults,
            WhatsAppVariableResolver::getAvailableDataSources(),
        );

        return [
            1 => [
                'variable' => '{{1}}',
                ...$placeholderData,
            ],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $existing
     * @param  array<string, mixed>  $defaults
     * @param  array<string, array{label: string, group: string, example: string}>  $sources
     * @return array{source: string, placeholder: string, example: string, type: string, name: string}
     */
    private static function mergePlaceholderData(array $existing, array $defaults, array $sources): array
    {
        $existingSource = $existing['source'] ?? null;
        $existingPlaceholder = $existing['placeholder'] ?? null;
        $existingExample = $existing['example'] ?? null;
        $existingType = $existing['type'] ?? null;
        $existingName = $existing['name'] ?? null;

        $defaultSource = $defaults['source'] ?? 'custom';
        $defaultPlaceholder = $defaults['placeholder'] ?? 'Variable';
        $defaultExample = $defaults['example'] ?? 'Example';
        $defaultType = $defaults['type'] ?? 'text';
        $defaultName = $defaults['name'] ?? 'variable';

        $source = is_scalar($existingSource) && filled($existingSource) ? (string) $existingSource : (is_scalar($defaultSource) ? (string) $defaultSource : 'custom');
        $sourceLabel = isset($sources[$source]) ? $sources[$source]['label'] : null;
        $sourceExample = isset($sources[$source]) ? $sources[$source]['example'] : null;

        $placeholder = is_scalar($existingPlaceholder) && filled($existingPlaceholder)
            ? (string) $existingPlaceholder
            : ($sourceLabel ?? (is_scalar($defaultPlaceholder) ? (string) $defaultPlaceholder : 'Variable'));
        $example = is_scalar($existingExample) && filled($existingExample)
            ? (string) $existingExample
            : ($sourceExample ?? (is_scalar($defaultExample) ? (string) $defaultExample : 'Example'));
        $type = is_scalar($existingType) && filled($existingType) ? (string) $existingType : (is_scalar($defaultType) ? (string) $defaultType : 'text');
        $name = is_scalar($existingName) && filled($existingName) ? (string) $existingName : (is_scalar($defaultName) ? (string) $defaultName : 'variable');

        return [
            'source' => $source,
            'placeholder' => $placeholder,
            'example' => $example,
            'type' => $type,
            'name' => $name,
        ];
    }
}
