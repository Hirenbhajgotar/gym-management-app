<?php

declare(strict_types=1);

namespace App\Services\Twilio;

use App\Models\WhatsAppTemplate;

/**
 * Builds the Twilio Content `types` payload for WhatsApp template submission.
 *
 * Body-only templates use `twilio/text`. A Template footer switches the payload
 * to `twilio/card`, with the converted body as `title` and the footer as
 * `subtitle`; `media` is supplied by the media submission path.
 */
final class TwilioContentPayloadBuilder
{
    public const CONTENT_TYPE_TEXT = 'twilio/text';

    public const CONTENT_TYPE_CARD = 'twilio/card';

    /**
     * @param  list<string>  $mediaUrls
     * @return array<string, array<string, mixed>>
     */
    public function build(WhatsAppTemplate $template, array $mediaUrls = []): array
    {
        $body = self::toTwilioBody((string) $template->body);
        $footer = self::footer($template);
        $media = array_values(array_filter(
            $mediaUrls,
            static fn (string $url): bool => trim($url) !== '',
        ));

        if ($footer === null && $media === []) {
            return [
                self::CONTENT_TYPE_TEXT => [
                    'body' => $body,
                ],
            ];
        }

        $card = [
            'title' => $body,
        ];

        if ($footer !== null) {
            $card['subtitle'] = $footer;
        }

        if ($media !== []) {
            $card['media'] = $media;
        }

        return [
            self::CONTENT_TYPE_CARD => $card,
        ];
    }

    public static function toTwilioBody(string $canonicalBody): string
    {
        $converted = preg_replace(
            '/(?<!\*)\*([^*\n]+)\*(?!\*)/u',
            '**$1**',
            $canonicalBody,
        ) ?? $canonicalBody;

        $converted = preg_replace(
            '/(?<!_)_([^_\n]+)_(?!_)/u',
            '*$1*',
            $converted,
        ) ?? $converted;

        $normalized = preg_replace('/\r\n|\r|\n/u', "\n", $converted) ?? $converted;
        $normalized = preg_replace('/[ \t]*\n[ \t]*/u', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/[ \t]+/u', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private static function footer(WhatsAppTemplate $template): ?string
    {
        $footer = $template->footer;

        if (! is_string($footer) || trim($footer) === '') {
            return null;
        }

        return $footer;
    }
}
