<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Canonical WhatsApp template Variable map helpers.
 *
 * Canonical storage in the `variable_placeholder` JSON column splits header
 * and body maps: `{"header": {"1": {...}}, "body": {"1": {...}}}`. Legacy
 * numeric-key maps are treated as the body map and wrapped under `body`.
 */
final class TemplateVariableMap
{
    public static function isCanonical(mixed $value): bool
    {
        return is_array($value)
            && (array_key_exists('header', $value) || array_key_exists('body', $value));
    }

    /**
     * @return array{header: array<array-key, mixed>, body: array<array-key, mixed>}|null
     */
    public static function normalize(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        if (self::isCanonical($value)) {
            $header = $value['header'] ?? [];
            $body = $value['body'] ?? [];

            return [
                'header' => is_array($header) ? $header : [],
                'body' => is_array($body) ? $body : [],
            ];
        }

        return [
            'header' => [],
            'body' => $value,
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function header(mixed $value): array
    {
        $normalized = self::normalize($value);

        return $normalized === null ? [] : $normalized['header'];
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function body(mixed $value): array
    {
        $normalized = self::normalize($value);

        return $normalized === null ? [] : $normalized['body'];
    }
}
