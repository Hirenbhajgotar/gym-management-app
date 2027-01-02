<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use InvalidArgumentException;

/**
 * Variable token helpers for a single WhatsApp template component map.
 *
 * Header and body each have an independent Variable map: next-token numbering
 * is computed per component, and deleting a token from the middle densely
 * renumbers the surviving tokens to 1..N while re-keying their mapping entries.
 */
final class TemplateVariableEditor
{
    public const COMPONENT_HEADER = 'header';

    public const COMPONENT_BODY = 'body';

    /**
     * @return list<int>
     */
    public static function tokenNumbers(string $text): array
    {
        preg_match_all('/\{\{(\d+)\}\}/', $text, $matches);

        $numbers = array_values(array_unique(array_map(
            static fn (string $number): int => (int) $number,
            $matches[1] ?? [],
        )));
        sort($numbers);

        return $numbers;
    }

    public static function nextTokenNumber(string $text): int
    {
        $numbers = self::tokenNumbers($text);

        return $numbers === [] ? 1 : max($numbers) + 1;
    }

    public static function nextToken(string $component, ?string $text): string
    {
        self::assertComponent($component);

        return '{{' . self::nextTokenNumber($text ?? '') . '}}';
    }

    public static function insertAt(string $text, string $insert, ?int $position = null): string
    {
        $length = mb_strlen($text, 'UTF-8');
        $position = $position ?? $length;
        $position = max(0, min($position, $length));

        return mb_substr($text, 0, $position, 'UTF-8')
            . $insert
            . mb_substr($text, $position, null, 'UTF-8');
    }

    /**
     * Densely renumber tokens in one component text and re-key its Variable map.
     *
     * @param  array<array-key, mixed>  $map
     * @return array{text: string, map: array<int, mixed>}
     */
    public static function densify(string $text, array $map): array
    {
        $numbers = self::tokenNumbers($text);
        $mapping = [];

        foreach ($numbers as $index => $oldNumber) {
            $mapping[$oldNumber] = $index + 1;
        }

        $newText = preg_replace_callback(
            '/\{\{(\d+)\}\}/',
            static function (array $matches) use ($mapping): string {
                $oldNumber = (int) $matches[1];

                return '{{' . ($mapping[$oldNumber] ?? $oldNumber) . '}}';
            },
            $text,
        ) ?? $text;

        $newMap = [];

        foreach ($mapping as $oldNumber => $newNumber) {
            if (array_key_exists($oldNumber, $map)) {
                $entry = $map[$oldNumber];
            } elseif (array_key_exists($newNumber, $map)) {
                $entry = $map[$newNumber];
            } else {
                continue;
            }

            if (is_array($entry) && array_key_exists('variable', $entry)) {
                $entry['variable'] = '{{' . $newNumber . '}}';
            }

            $newMap[$newNumber] = $entry;
        }

        return ['text' => $newText, 'map' => $newMap];
    }

    private static function assertComponent(string $component): void
    {
        if (! in_array($component, [self::COMPONENT_HEADER, self::COMPONENT_BODY], true)) {
            throw new InvalidArgumentException('Unknown WhatsApp template variable component: ' . $component);
        }
    }
}
