<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Single shared server-side validator for WhatsApp template content.
 *
 * Covers the Admin form, SuperAdmin form, service persistence, and provider
 * submission paths so tampered state cannot bypass the authoring rules.
 */
final class TemplateContentValidator
{
    public const HEADER_TEXT_MAX_LENGTH = 60;

    public const FOOTER_MAX_LENGTH = 60;

    public const INVALID_HEADER_TYPE_MESSAGE = 'The header modality must be one of: none, text, image, or document.';

    public const TWILIO_TEXT_HEADER_MESSAGE = 'Text headers are not available on Twilio-provisioned gyms because Twilio card headers require button actions, which are not supported yet.';

    public const HEADER_TEXT_REQUIRED_MESSAGE = 'The header text is required when the text header modality is selected.';

    public const HEADER_TEXT_TOO_LONG_MESSAGE = 'The header text may not be longer than 60 characters.';

    public const HEADER_TEXT_TOO_MANY_VARIABLES_MESSAGE = 'The header text may contain at most one variable.';

    public const HEADER_TEXT_INVALID_VARIABLE_MESSAGE = 'The header text variable must be {{1}}.';

    public const HEADER_TEXT_MARKDOWN_MESSAGE = 'The header text cannot contain Markdown special characters (*, _, ~, or `) on Meta.';

    public const HEADER_TEXT_NOT_ALLOWED_MESSAGE = 'The header text must be empty unless the text header modality is selected.';

    public const FOOTER_TOO_LONG_MESSAGE = 'The template footer may not be longer than 60 characters.';

    public const FOOTER_VARIABLES_MESSAGE = 'The template footer cannot contain variables ({{1}}, {{2}}, etc.); it must be static text.';

    public const FOOTER_TWILIO_NEWLINES_MESSAGE = 'The template footer cannot contain newlines on Twilio (error 63040). Use a single line of text.';

    public const FOOTER_TWILIO_EMOJI_MESSAGE = 'The template footer cannot contain emojis on Twilio (error 63040). Use plain text only.';

    public const MEDIA_REQUIRED_MESSAGE = 'A media file is required when the image or document header modality is selected.';

    public const MEDIA_NOT_ALLOWED_MESSAGE = 'Media must be empty unless the image or document header modality is selected.';

    public const MEDIA_FILENAME_REQUIRED_MESSAGE = 'The media filename is required when a media header is set.';

    public const MEDIA_MIME_REQUIRED_MESSAGE = 'The media MIME type is required when a media header is set.';

    public const MEDIA_SIZE_REQUIRED_MESSAGE = 'The media file size is required when a media header is set.';

    public const MEDIA_SIZE_INVALID_MESSAGE = 'The media file size must be a positive number of bytes.';

    public const IMAGE_INVALID_MIME_MESSAGE = 'Image headers must be JPEG or PNG files.';

    public const DOCUMENT_INVALID_MIME_MESSAGE = 'Document headers must be PDF files.';

    public const IMAGE_INVALID_EXTENSION_MESSAGE = 'Image header files must use the jpg, jpeg, or png extension.';

    public const DOCUMENT_INVALID_EXTENSION_MESSAGE = 'Document header files must use the pdf extension.';

    public const MEDIA_MIME_EXTENSION_MISMATCH_MESSAGE = 'The media file MIME type does not match its file extension.';

    public const IMAGE_TOO_LARGE_MESSAGE = 'Image headers may not be larger than 5 MB.';

    public const DOCUMENT_TOO_LARGE_MESSAGE = 'Document headers may not be larger than 16 MB.';

    public const IMAGE_INVALID_CONTENT_MESSAGE = 'Image headers must be valid JPEG or PNG image content.';

    public const IMAGE_INVALID_DIMENSIONS_MESSAGE = 'Image headers must be at most 4096 pixels on each edge.';

    public const IMAGE_INVALID_FORMAT_MESSAGE = 'Image headers must be 8-bit RGB or RGBA images.';

    public const MEDIA_DISK_NOT_PUBLIC_MESSAGE = 'The configured media disk must use public visibility.';

    public const MEDIA_URL_NOT_HTTPS_MESSAGE = 'The media public URL must use HTTPS.';

    public const MEDIA_URL_NO_EXTENSION_MESSAGE = 'The media public URL must include a file extension.';

    public const BODY_MAX_LENGTH = 1024;

    public const BODY_TOO_LONG_MESSAGE = 'The template body may not be longer than 1024 characters.';

    public const BODY_STARTS_WITH_VARIABLE_MESSAGE = 'The template body cannot start with a variable.';

    public const BODY_ENDS_WITH_VARIABLE_MESSAGE = 'The template body cannot end with a variable.';

    /**
     * @return array<string, list<string>>
     */
    public static function headerErrors(mixed $headerType, mixed $headerText, ?string $providerType = null): array
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $modality = self::modalityValue($headerType) ?? WhatsAppTemplateHeaderTypeEnum::NONE->value;
        $validModalities = array_map(
            static fn (WhatsAppTemplateHeaderTypeEnum $case): string => $case->value,
            WhatsAppTemplateHeaderTypeEnum::cases(),
        );

        if (! in_array($modality, $validModalities, true)) {
            $errors['header_type'][] = self::INVALID_HEADER_TYPE_MESSAGE;

            return $errors;
        }

        if ($modality !== WhatsAppTemplateHeaderTypeEnum::TEXT->value) {
            if (is_string($headerText) && trim($headerText) !== '') {
                $errors['header_text'][] = self::HEADER_TEXT_NOT_ALLOWED_MESSAGE;
            }

            return $errors;
        }

        if ($providerType === WhatsAppProviderTypeEnum::TWILIO->value) {
            $errors['header_type'][] = self::TWILIO_TEXT_HEADER_MESSAGE;
        }

        $text = is_string($headerText) ? $headerText : '';

        if (trim($text) === '') {
            $errors['header_text'][] = self::HEADER_TEXT_REQUIRED_MESSAGE;

            return $errors;
        }

        if (mb_strlen($text, 'UTF-8') > self::HEADER_TEXT_MAX_LENGTH) {
            $errors['header_text'][] = self::HEADER_TEXT_TOO_LONG_MESSAGE;
        }

        preg_match_all('/\{\{(.*?)\}\}/', $text, $matches);
        $tokens = $matches[0];

        if (count($tokens) > 1) {
            $errors['header_text'][] = self::HEADER_TEXT_TOO_MANY_VARIABLES_MESSAGE;
        } elseif (count($tokens) === 1 && $tokens[0] !== '{{1}}') {
            $errors['header_text'][] = self::HEADER_TEXT_INVALID_VARIABLE_MESSAGE;
        }

        if ($providerType !== WhatsAppProviderTypeEnum::TWILIO->value && preg_match('/[*_~`]/', $text) === 1) {
            $errors['header_text'][] = self::HEADER_TEXT_MARKDOWN_MESSAGE;
        }

        return $errors;
    }

    /**
     * @return array<string, list<string>>
     */
    public static function footerErrors(mixed $footer, ?string $providerType = null): array
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        if (! is_string($footer) || trim($footer) === '') {
            return $errors;
        }

        if (mb_strlen($footer, 'UTF-8') > self::FOOTER_MAX_LENGTH) {
            $errors['footer'][] = self::FOOTER_TOO_LONG_MESSAGE;
        }

        if (preg_match('/\{\{.*?\}\}/s', $footer) === 1) {
            $errors['footer'][] = self::FOOTER_VARIABLES_MESSAGE;
        }

        if ($providerType === WhatsAppProviderTypeEnum::TWILIO->value) {
            if (preg_match('/[\r\n]/', $footer) === 1) {
                $errors['footer'][] = self::FOOTER_TWILIO_NEWLINES_MESSAGE;
            }

            if (self::containsEmoji($footer)) {
                $errors['footer'][] = self::FOOTER_TWILIO_EMOJI_MESSAGE;
            }
        }

        return $errors;
    }

    /**
     * Validate the single current media file metadata against the header modality.
     *
     * @return array<string, list<string>>
     */
    public static function mediaErrors(
        mixed $headerType,
        mixed $mediaPath,
        mixed $mediaFilename,
        mixed $mediaMime,
        mixed $mediaSize,
    ): array {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $modality = self::modalityValue($headerType) ?? WhatsAppTemplateHeaderTypeEnum::NONE->value;
        $validModalities = array_map(
            static fn (WhatsAppTemplateHeaderTypeEnum $case): string => $case->value,
            WhatsAppTemplateHeaderTypeEnum::cases(),
        );

        if (! in_array($modality, $validModalities, true)) {
            return $errors;
        }

        if (! TemplateMediaStorage::isMediaModality($modality)) {
            if (
                self::mediaString($mediaPath) !== null
                || self::mediaString($mediaFilename) !== null
                || self::mediaString($mediaMime) !== null
                || ($mediaSize !== null && $mediaSize !== '')
            ) {
                $errors['media_path'][] = self::MEDIA_NOT_ALLOWED_MESSAGE;
            }

            return $errors;
        }

        $path = self::mediaString($mediaPath);

        if ($path === null) {
            $errors['media_path'][] = self::MEDIA_REQUIRED_MESSAGE;

            return $errors;
        }

        $allowedExtensions = TemplateMediaStorage::allowedExtensionsFor($modality);
        $allowedMimeTypes = TemplateMediaStorage::allowedMimeTypesFor($modality);
        $invalidMimeMessage = $modality === 'image'
            ? self::IMAGE_INVALID_MIME_MESSAGE
            : self::DOCUMENT_INVALID_MIME_MESSAGE;
        $invalidExtensionMessage = $modality === 'image'
            ? self::IMAGE_INVALID_EXTENSION_MESSAGE
            : self::DOCUMENT_INVALID_EXTENSION_MESSAGE;

        $pathExtension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($pathExtension === '' || ! in_array($pathExtension, $allowedExtensions, true)) {
            $errors['media_path'][] = $invalidExtensionMessage;
        }

        $filename = self::mediaString($mediaFilename);

        if ($filename === null) {
            $errors['media_filename'][] = self::MEDIA_FILENAME_REQUIRED_MESSAGE;
        } else {
            $filenameExtension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if ($filenameExtension === '' || ! in_array($filenameExtension, $allowedExtensions, true)) {
                $errors['media_filename'][] = $invalidExtensionMessage;
            }
        }

        $mime = self::mediaString($mediaMime);

        if ($mime === null) {
            $errors['media_mime'][] = self::MEDIA_MIME_REQUIRED_MESSAGE;
        } else {
            $mime = strtolower($mime);

            if (! in_array($mime, $allowedMimeTypes, true)) {
                $errors['media_mime'][] = $invalidMimeMessage;
            } else {
                $mismatch = in_array($pathExtension, $allowedExtensions, true)
                    && ! TemplateMediaStorage::mimeMatchesExtension($mime, $pathExtension, $modality);

                if (! $mismatch && $filename !== null) {
                    $filenameExtension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                    $mismatch = in_array($filenameExtension, $allowedExtensions, true)
                        && ! TemplateMediaStorage::mimeMatchesExtension($mime, $filenameExtension, $modality);
                }

                if ($mismatch) {
                    $errors['media_mime'][] = self::MEDIA_MIME_EXTENSION_MISMATCH_MESSAGE;
                }
            }
        }

        $maxBytes = TemplateMediaStorage::maxBytesFor($modality);
        $size = null;

        if ($mediaSize === null || $mediaSize === '') {
            $errors['media_size'][] = self::MEDIA_SIZE_REQUIRED_MESSAGE;
        } elseif (! is_numeric($mediaSize)) {
            $errors['media_size'][] = self::MEDIA_SIZE_INVALID_MESSAGE;
        } else {
            $size = (int) $mediaSize;

            if ($size <= 0) {
                $errors['media_size'][] = self::MEDIA_SIZE_INVALID_MESSAGE;
            } elseif ($maxBytes !== null && $size > $maxBytes) {
                $errors['media_size'][] = $modality === 'image'
                    ? self::IMAGE_TOO_LARGE_MESSAGE
                    : self::DOCUMENT_TOO_LARGE_MESSAGE;
            }
        }

        if (! TemplateMediaStorage::diskHasPublicVisibility()) {
            $errors['media_path'][] = self::MEDIA_DISK_NOT_PUBLIC_MESSAGE;
        }

        $url = TemplateMediaStorage::publicUrl($path);

        if ($url !== null) {
            $scheme = parse_url($url, PHP_URL_SCHEME);

            if (! is_string($scheme) || strtolower($scheme) !== 'https') {
                $errors['media_path'][] = self::MEDIA_URL_NOT_HTTPS_MESSAGE;
            }

            $urlPath = parse_url($url, PHP_URL_PATH);
            $urlExtension = is_string($urlPath) ? pathinfo($urlPath, PATHINFO_EXTENSION) : '';

            if ($urlExtension === '') {
                $errors['media_path'][] = self::MEDIA_URL_NO_EXTENSION_MESSAGE;
            }
        }

        return $errors;
    }

    /**
     * Server-side validation of uploaded files beyond the FileUpload control.
     *
     * @return array<string, list<string>>
     */
    public static function mediaUploadErrors(mixed $headerType, mixed $value): array
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];
        $modality = self::modalityValue($headerType) ?? WhatsAppTemplateHeaderTypeEnum::NONE->value;

        if (! TemplateMediaStorage::isMediaModality($modality)) {
            return $errors;
        }

        $maxBytes = TemplateMediaStorage::maxBytesFor($modality);
        $allowedExtensions = TemplateMediaStorage::allowedExtensionsFor($modality);
        $allowedMimeTypes = TemplateMediaStorage::allowedMimeTypesFor($modality);
        $invalidMimeMessage = $modality === 'image'
            ? self::IMAGE_INVALID_MIME_MESSAGE
            : self::DOCUMENT_INVALID_MIME_MESSAGE;
        $invalidExtensionMessage = $modality === 'image'
            ? self::IMAGE_INVALID_EXTENSION_MESSAGE
            : self::DOCUMENT_INVALID_EXTENSION_MESSAGE;

        foreach (self::extractUploadedFiles($value) as $file) {
            $messages = [];
            $extension = strtolower((string) $file->getClientOriginalExtension());
            $mime = strtolower((string) ($file->getMimeType() ?? ''));

            if ($extension === '' || ! in_array($extension, $allowedExtensions, true)) {
                $messages[] = $invalidExtensionMessage;
            }

            if ($mime === '' || ! in_array($mime, $allowedMimeTypes, true)) {
                $messages[] = $invalidMimeMessage;
            } elseif (
                $extension !== ''
                && in_array($extension, $allowedExtensions, true)
                && ! TemplateMediaStorage::mimeMatchesExtension($mime, $extension, $modality)
            ) {
                $messages[] = self::MEDIA_MIME_EXTENSION_MISMATCH_MESSAGE;
            }

            $size = (int) $file->getSize();

            if ($size <= 0) {
                $messages[] = self::MEDIA_SIZE_INVALID_MESSAGE;
            } elseif ($maxBytes !== null && $size > $maxBytes) {
                $messages[] = $modality === 'image'
                    ? self::IMAGE_TOO_LARGE_MESSAGE
                    : self::DOCUMENT_TOO_LARGE_MESSAGE;
            }

            if ($modality === 'image') {
                $realPath = $file->getRealPath();
                $info = is_string($realPath) && $realPath !== '' && is_file($realPath)
                    ? @getimagesize($realPath)
                    : false;

                if (! is_array($info)) {
                    $messages[] = self::IMAGE_INVALID_CONTENT_MESSAGE;
                } else {
                    $width = (int) ($info[0] ?? 0);
                    $height = (int) ($info[1] ?? 0);

                    if ($width <= 0 || $height <= 0 || $width > 4096 || $height > 4096) {
                        $messages[] = self::IMAGE_INVALID_DIMENSIONS_MESSAGE;
                    }

                    $bits = $info['bits'] ?? null;
                    $channels = $info['channels'] ?? null;

                    if (
                        (is_int($bits) && $bits !== 8)
                        || (is_int($channels) && ! in_array($channels, [3, 4], true))
                    ) {
                        $messages[] = self::IMAGE_INVALID_FORMAT_MESSAGE;
                    }
                }
            }

            if ($messages !== []) {
                $errors['media_path'] = [...($errors['media_path'] ?? []), ...$messages];
            }
        }

        if (isset($errors['media_path'])) {
            $errors['media_path'] = array_values(array_unique($errors['media_path']));
        }

        return $errors;
    }

    public static function mediaUploadValidationRule(mixed $headerType): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($headerType): void {
            foreach (self::mediaUploadErrors($headerType, $value) as $messages) {
                foreach ($messages as $message) {
                    $fail($message);
                }
            }
        };
    }

    /**
     * Validate the stored marker body string: the 1024-character limit is
     * counted against canonical markers, never against editor HTML.
     *
     * @return array<string, list<string>>
     */
    public static function bodyErrors(mixed $body): array
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        if (! is_string($body) || $body === '') {
            return $errors;
        }

        if (mb_strlen($body, 'UTF-8') > self::BODY_MAX_LENGTH) {
            $errors['body'][] = self::BODY_TOO_LONG_MESSAGE;
        }

        $trimmed = trim($body);

        if (preg_match('/^\{\{\d+\}\}/', $trimmed) === 1) {
            $errors['body'][] = self::BODY_STARTS_WITH_VARIABLE_MESSAGE;
        }

        if (preg_match('/\{\{\d+\}\}$/', $trimmed) === 1) {
            $errors['body'][] = self::BODY_ENDS_WITH_VARIABLE_MESSAGE;
        }

        return $errors;
    }

    public static function bodyValidationRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            foreach (self::bodyErrors($value)['body'] ?? [] as $message) {
                $fail($message);
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertHeaderData(array $data, ?string $providerType = null): void
    {
        $errors = self::headerErrors(
            $data['header_type'] ?? null,
            $data['header_text'] ?? null,
            $providerType,
        );

        foreach (self::mediaErrors(
            $data['header_type'] ?? null,
            $data['media_path'] ?? null,
            $data['media_filename'] ?? null,
            $data['media_mime'] ?? null,
            $data['media_size'] ?? null,
        ) as $field => $messages) {
            $errors[$field] = [...($errors[$field] ?? []), ...$messages];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertFooterData(array $data, ?string $providerType = null): void
    {
        $errors = self::footerErrors($data['footer'] ?? null, $providerType);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertContentData(array $data, ?string $providerType = null): void
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        foreach ([
            self::headerErrors($data['header_type'] ?? null, $data['header_text'] ?? null, $providerType),
            self::mediaErrors(
                $data['header_type'] ?? null,
                $data['media_path'] ?? null,
                $data['media_filename'] ?? null,
                $data['media_mime'] ?? null,
                $data['media_size'] ?? null,
            ),
            self::footerErrors($data['footer'] ?? null, $providerType),
            self::bodyErrors($data['body'] ?? null),
        ] as $groupErrors) {
            foreach ($groupErrors as $field => $messages) {
                $errors[$field] = [...($errors[$field] ?? []), ...$messages];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Validate content from a Filament form and prefix errors with the form
     * state path so the message attaches to the matching field.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertFormContentData(array $data, ?string $providerType = null): void
    {
        try {
            self::assertContentData($data, $providerType);
        } catch (ValidationException $exception) {
            $prefixed = [];

            foreach ($exception->errors() as $field => $messages) {
                $key = str_starts_with($field, 'data.') ? $field : 'data.' . $field;
                $prefixed[$key] = $messages;
            }

            throw ValidationException::withMessages($prefixed);
        }
    }

    /**
     * @throws ValidationException
     */
    public static function assertTemplateValid(WhatsAppTemplate $template, ?string $providerType = null): void
    {
        $attributes = $template->getAttributes();

        self::assertContentData([
            'header_type' => $attributes['header_type'] ?? null,
            'header_text' => $attributes['header_text'] ?? null,
            'media_path' => $attributes['media_path'] ?? null,
            'media_filename' => $attributes['media_filename'] ?? null,
            'media_mime' => $attributes['media_mime'] ?? null,
            'media_size' => $attributes['media_size'] ?? null,
            'footer' => $attributes['footer'] ?? null,
        ], $providerType);
    }

    public static function headerTypeValidationRule(?string $providerType): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($providerType): void {
            $errors = self::headerErrors($value, null, $providerType);

            foreach ($errors['header_type'] ?? [] as $message) {
                $fail($message);
            }
        };
    }

    public static function headerTextValidationRule(mixed $headerType, ?string $providerType): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($headerType, $providerType): void {
            if (self::modalityValue($headerType) !== WhatsAppTemplateHeaderTypeEnum::TEXT->value) {
                return;
            }

            $errors = self::headerErrors($headerType, $value, $providerType);

            foreach ($errors['header_text'] ?? [] as $message) {
                $fail($message);
            }
        };
    }

    public static function footerValidationRule(?string $providerType): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($providerType): void {
            foreach (self::footerErrors($value, $providerType)['footer'] ?? [] as $message) {
                $fail($message);
            }
        };
    }

    public static function firstError(ValidationException $exception): string
    {
        /** @var array<string, list<string>> $errors */
        $errors = $exception->errors();

        foreach ($errors as $messages) {
            foreach ($messages as $message) {
                if ($message !== '') {
                    return $message;
                }
            }
        }

        return 'Template content is invalid.';
    }

    private static function modalityValue(mixed $headerType): ?string
    {
        if ($headerType instanceof WhatsAppTemplateHeaderTypeEnum) {
            return $headerType->value;
        }

        if ($headerType === null) {
            return null;
        }

        if (is_string($headerType)) {
            $trimmed = trim($headerType);

            return $trimmed === '' ? null : $trimmed;
        }

        return is_scalar($headerType) ? (string) $headerType : 'invalid';
    }

    private static function containsEmoji(string $text): bool
    {
        $withoutTextSymbols = preg_replace('/[©®™]/u', '', $text);

        return is_string($withoutTextSymbols)
            && preg_match('/[\p{Emoji_Presentation}\p{Extended_Pictographic}\x{FE0F}]/u', $withoutTextSymbols) === 1;
    }

    private static function mediaString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return list<UploadedFile>
     */
    private static function extractUploadedFiles(mixed $value): array
    {
        if ($value instanceof UploadedFile) {
            return [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $files = [];

        foreach ($value as $item) {
            foreach (self::extractUploadedFiles($item) as $file) {
                $files[] = $file;
            }
        }

        return $files;
    }
}
