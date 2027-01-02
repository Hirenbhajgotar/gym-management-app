<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * Converts between Filament rich-editor HTML and the canonical Meta marker
 * string stored in WhatsApp templates.
 *
 * Canonical storage is plain text with *bold*, _italic_, ~strikethrough~,
 * literal newlines and emoji. No HTML is ever persisted or sent to providers.
 */
final class TemplateBodySerializer
{
    private const HTML_TAG_PATTERN = '/<(?:p|div|br|strong|b|em|i|s|del|strike|span|ul|ol|li|h[1-6]|blockquote|table|tbody|thead|tr|td|th)\b[^>]*>/i';

    /**
     * @var array<int, string>
     */
    private const BLOCK_TAGS = [
        'p',
        'div',
        'li',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'blockquote',
        'ul',
        'ol',
        'table',
        'thead',
        'tbody',
        'tr',
    ];

    public static function htmlToMarkers(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $html);

        if (preg_match(self::HTML_TAG_PATTERN, $normalized) !== 1) {
            return $normalized;
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="utf-8" ?><html><body><div id="__wa_body_root">' . $normalized . '</div></body></html>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $root = $xpath->query('//div[@id="__wa_body_root"]')?->item(0);

        if (! $root instanceof DOMNode) {
            return $normalized;
        }

        return trim(self::renderChildren($root), "\n");
    }

    public static function markersToHtml(?string $markers): string
    {
        if ($markers === null || $markers === '') {
            return '';
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $markers);
        $lines = explode("\n", $normalized);
        $html = '';

        foreach ($lines as $line) {
            $escaped = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $formatted = self::formatMarkerLine($escaped);

            $html .= $formatted === ''
                ? '<p><br></p>'
                : '<p>' . $formatted . '</p>';
        }

        return $html;
    }

    /**
     * Render canonical markers as escaped inline preview HTML, preserving
     * emoji and turning newlines into <br> tags.
     */
    public static function markersToInlineHtml(?string $markers): string
    {
        if ($markers === null || $markers === '') {
            return '';
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $markers);
        $lines = explode("\n", $normalized);
        $html = [];

        foreach ($lines as $line) {
            $escaped = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html[] = self::formatMarkerLine($escaped);
        }

        return implode('<br>', $html);
    }

    private static function renderChildren(DOMNode $node): string
    {
        $output = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $output .= str_replace("\u{00A0}", ' ', $child->nodeValue ?? '');

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if ($tag === 'br') {
                $output .= "\n";

                continue;
            }

            if (in_array($tag, ['script', 'style'], true)) {
                continue;
            }

            if (in_array($tag, self::BLOCK_TAGS, true)) {
                $inner = self::renderChildren($child);

                if ($inner === '' || ! str_ends_with($inner, "\n")) {
                    $inner .= "\n";
                }

                $output .= $inner;

                continue;
            }

            $inner = self::renderChildren($child);

            $output .= match ($tag) {
                'strong', 'b' => '*' . $inner . '*',
                'em', 'i' => '_' . $inner . '_',
                'del', 's', 'strike' => '~' . $inner . '~',
                default => $inner,
            };
        }

        return $output;
    }

    private static function formatMarkerLine(string $line): string
    {
        $formatted = preg_replace('/~([^~]+)~/u', '<del>$1</del>', $line) ?? $line;
        $formatted = preg_replace('/_([^_]+)_/u', '<em>$1</em>', $formatted) ?? $formatted;

        return preg_replace('/\*([^*]+)\*/u', '<strong>$1</strong>', $formatted) ?? $formatted;
    }
}
