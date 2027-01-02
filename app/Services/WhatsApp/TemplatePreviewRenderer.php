<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use App\Support\TemplateVariableMap;

/**
 * Shared renderer and sample-resolution helper for WhatsApp template previews.
 *
 * Serves the Admin and SuperAdmin form previews, the template list preview
 * modal, template preview components, and broadcast previews. It renders
 * canonical Meta markers (*bold*, _italic_, ~strikethrough~) as escaped HTML,
 * preserves emoji and newlines, resolves positional variables from separate
 * header and body Variable maps, and describes the header (text or media
 * thumbnail/badge) and static footer.
 */
final class TemplatePreviewRenderer
{
    /**
     * @var array<int, string>
     */
    public const DEFAULT_BODY_SAMPLES = [
        1 => 'John Doe',
        2 => 'FitZone Gym',
        3 => 'March 15, 2026',
        4 => '₹1,499',
        5 => '30 days',
        6 => 'Premium Plan',
    ];

    /**
     * @var array<int, string>
     */
    public const DEFAULT_HEADER_SAMPLES = [
        1 => 'John Doe',
    ];

    /**
     * Build the preview view model from template attributes or form state.
     *
     * @param  array<string, mixed>  $data  Template attributes or form state (body must be canonical markers)
     * @param  array{body?: array<array-key, mixed>, header?: array<array-key, mixed>}  $overrides  Optional live values keyed by variable number
     * @return array{
     *     header: array<string, mixed>|null,
     *     header_type: string,
     *     body: string,
     *     body_html: string,
     *     body_samples: array<string, string>,
     *     header_samples: array<string, string>,
     *     footer: string|null,
     *     has_header: bool,
     *     has_body: bool,
     *     has_footer: bool,
     *     has_content: bool
     * }
     */
    public static function forData(array $data, array $overrides = []): array
    {
        $placeholder = $data['variable_placeholder'] ?? [];
        $body = is_string($data['body'] ?? null) ? $data['body'] : '';
        $headerType = TemplateContentNormalizer::normalizeModality($data['header_type'] ?? null);

        $bodyOverrides = is_array($overrides['body'] ?? null) ? $overrides['body'] : [];
        $headerOverrides = is_array($overrides['header'] ?? null) ? $overrides['header'] : [];

        $bodySamples = self::sampleValues($body, TemplateVariableMap::body($placeholder), self::DEFAULT_BODY_SAMPLES, $bodyOverrides);
        $headerText = is_string($data['header_text'] ?? null) ? $data['header_text'] : null;
        $headerSamples = self::sampleValues($headerText ?? '', TemplateVariableMap::header($placeholder), self::DEFAULT_HEADER_SAMPLES, $headerOverrides);

        $bodyHtml = self::renderBody($body, $bodySamples);
        $header = self::buildHeader(
            $headerType,
            $headerText,
            $headerSamples,
            $data['media_path'] ?? null,
            $data['media_filename'] ?? null,
            $data['media_mime'] ?? null,
            $data['media_size'] ?? null,
        );
        $footer = self::normalizeFooter($data['footer'] ?? null);

        $hasHeader = $header !== null;
        $hasBody = $bodyHtml !== '';
        $hasFooter = $footer !== null;

        return [
            'header' => $header,
            'header_type' => $headerType,
            'body' => $body,
            'body_html' => $bodyHtml,
            'body_samples' => $bodySamples,
            'header_samples' => $headerSamples,
            'footer' => $footer,
            'has_header' => $hasHeader,
            'has_body' => $hasBody,
            'has_footer' => $hasFooter,
            'has_content' => $hasHeader || $hasBody || $hasFooter,
        ];
    }

    /**
     * Build the preview view model from a WhatsApp template model.
     *
     * @param  array{body?: array<array-key, mixed>, header?: array<array-key, mixed>}  $overrides
     * @return array<string, mixed>
     */
    public static function forTemplate(WhatsAppTemplate $template, array $overrides = []): array
    {
        return self::forData([
            'body' => $template->body,
            'header_type' => $template->header_type,
            'header_text' => $template->header_text,
            'footer' => $template->footer,
            'media_path' => $template->media_path,
            'media_filename' => $template->media_filename,
            'media_mime' => $template->media_mime,
            'media_size' => $template->media_size,
            'variable_placeholder' => $template->variable_placeholder,
        ], $overrides);
    }

    /**
     * Resolve positional `{{n}}` tokens to sample values for one Variable map.
     *
     * Precedence: live override, explicit example, placeholder label, then the
     * supplied defaults. Only tokens present in the marker string are returned.
     *
     * @param  array<array-key, mixed>  $variableMap
     * @param  array<int, string>  $defaults
     * @param  array<array-key, mixed>  $overrides
     * @return array<string, string>
     */
    public static function sampleValues(
        string $markers,
        array $variableMap,
        array $defaults = [],
        array $overrides = [],
    ): array {
        if ($markers === '' || preg_match_all('/\{\{(\d+)\}\}/', $markers, $matches) < 1) {
            return [];
        }

        $samples = [];
        $numbers = array_values(array_unique(array_map('intval', $matches[1] ?? [])));

        foreach ($numbers as $number) {
            $key = (string) $number;
            $override = $overrides[$key] ?? $overrides[$number] ?? null;

            if (is_scalar($override) && trim((string) $override) !== '') {
                $samples['{{' . $key . '}}'] = (string) $override;

                continue;
            }

            $entry = $variableMap[$key] ?? $variableMap[$number] ?? null;

            if (is_array($entry) && isset($entry[0]) && is_array($entry[0])) {
                $entry = $entry[0];
            }

            $value = null;

            if (is_array($entry)) {
                $example = $entry['example'] ?? null;
                $placeholder = $entry['placeholder'] ?? null;
                $value = is_scalar($example) && trim((string) $example) !== ''
                    ? (string) $example
                    : (is_scalar($placeholder) && trim((string) $placeholder) !== '' ? (string) $placeholder : null);
            } elseif (is_scalar($entry) && trim((string) $entry) !== '') {
                $value = (string) $entry;
            }

            $samples['{{' . $key . '}}'] = $value ?? ($defaults[$number] ?? 'Variable ' . $key);
        }

        return $samples;
    }

    /**
     * Render canonical markers as escaped inline HTML and resolve samples.
     *
     * @param  array<string, string>  $samples
     */
    public static function renderBody(?string $markers, array $samples = []): string
    {
        if ($markers === null || $markers === '') {
            return '';
        }

        $html = TemplateBodySerializer::markersToInlineHtml($markers);

        if ($samples === []) {
            return $html;
        }

        $escaped = [];

        foreach ($samples as $token => $value) {
            $escaped[$token] = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return strtr($html, $escaped);
    }

    /**
     * Resolve samples into escaped plain text (used for text headers, where
     * Meta forbids Markdown special characters).
     *
     * @param  array<string, string>  $samples
     */
    public static function renderPlainText(?string $text, array $samples = []): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $escaped = htmlspecialchars(str_replace(["\r\n", "\r"], "\n", $text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if ($samples === []) {
            return $escaped;
        }

        $escapedSamples = [];

        foreach ($samples as $token => $value) {
            $escapedSamples[$token] = htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return strtr($escaped, $escapedSamples);
    }

    /**
     * @param  array<string, string>  $headerSamples
     * @return array<string, mixed>|null
     */
    private static function buildHeader(
        string $headerType,
        ?string $headerText,
        array $headerSamples,
        mixed $mediaPath,
        mixed $mediaFilename,
        mixed $mediaMime,
        mixed $mediaSize,
    ): ?array {
        if ($headerType === WhatsAppTemplateHeaderTypeEnum::TEXT->value) {
            $textHtml = self::renderPlainText($headerText, $headerSamples);

            if ($textHtml === '') {
                return null;
            }

            return [
                'kind' => 'text',
                'text_html' => $textHtml,
                'media' => null,
            ];
        }

        if (! TemplateMediaStorage::isMediaModality($headerType)) {
            return null;
        }

        $path = self::firstString($mediaPath);
        $filename = self::firstString($mediaFilename) ?? ($path !== null ? basename($path) : null);
        $mime = self::firstString($mediaMime);
        $size = is_numeric($mediaSize) ? (int) $mediaSize : null;

        return [
            'kind' => $headerType,
            'text_html' => null,
            'media' => [
                'kind' => $headerType,
                'url' => $path !== null ? TemplateMediaStorage::publicUrl($path) : null,
                'filename' => $filename,
                'mime' => $mime,
                'size' => $size,
                'is_image' => $headerType === WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            ],
        ];
    }

    private static function normalizeFooter(mixed $footer): ?string
    {
        if (! is_string($footer) || trim($footer) === '') {
            return null;
        }

        return $footer;
    }

    private static function firstString(mixed $value): ?string
    {
        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                $string = self::firstString($item);

                if ($string !== null) {
                    return $string;
                }
            }
        }

        return null;
    }
}
