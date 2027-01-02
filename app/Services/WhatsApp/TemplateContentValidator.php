<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use Closure;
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
     * @throws ValidationException
     */
    public static function assertTemplateValid(WhatsAppTemplate $template, ?string $providerType = null): void
    {
        $attributes = $template->getAttributes();

        self::assertContentData([
            'header_type' => $attributes['header_type'] ?? null,
            'header_text' => $attributes['header_text'] ?? null,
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
}
