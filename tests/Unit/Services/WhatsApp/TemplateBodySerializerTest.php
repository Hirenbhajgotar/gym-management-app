<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Services\WhatsApp\TemplateBodySerializer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateBodySerializerTest extends TestCase
{
    #[Test]
    public function it_serializes_rich_editor_html_to_canonical_meta_markers(): void
    {
        $html = '<p>Hi <strong>John</strong>,</p><p><em>Remember</em> your <del>payment</del> today!</p>';

        $this->assertSame(
            "Hi *John*,\n_Remember_ your ~payment~ today!",
            TemplateBodySerializer::htmlToMarkers($html),
        );
    }

    #[Test]
    public function it_accepts_bold_italic_and_strike_tag_variants(): void
    {
        $html = '<p><b>Bold</b> <i>Italic</i> <s>Strike</s> <strike>Old strike</strike></p>';

        $this->assertSame(
            '*Bold* _Italic_ ~Strike~ ~Old strike~',
            TemplateBodySerializer::htmlToMarkers($html),
        );
    }

    #[Test]
    public function it_turns_paragraphs_and_br_tags_into_literal_newlines(): void
    {
        $html = '<p>Line one<br>Line two</p><p>Line three</p><p><br></p><p>Line four</p>';

        $this->assertSame(
            "Line one\nLine two\nLine three\n\nLine four",
            TemplateBodySerializer::htmlToMarkers($html),
        );
    }

    #[Test]
    public function it_preserves_emoji_and_decodes_html_entities(): void
    {
        $html = '<p>Ready 💪 &amp; &lt;set&gt; 🎉</p>';

        $this->assertSame(
            'Ready 💪 & <set> 🎉',
            TemplateBodySerializer::htmlToMarkers($html),
        );
    }

    #[Test]
    public function it_returns_plain_legacy_text_unchanged(): void
    {
        $legacy = "Hi {{1}}, your payment of ₹{{2}} is due.\nRenew today! 💪";

        $this->assertSame($legacy, TemplateBodySerializer::htmlToMarkers($legacy));
    }

    #[Test]
    public function it_parses_stored_markers_back_into_rich_editor_html(): void
    {
        $markers = "Hi *John*,\n_Remember_ your ~payment~ today! 😊";

        $this->assertSame(
            '<p>Hi <strong>John</strong>,</p><p><em>Remember</em> your <del>payment</del> today! 😊</p>',
            TemplateBodySerializer::markersToHtml($markers),
        );
    }

    #[Test]
    public function it_escapes_html_characters_when_parsing_markers_back_to_html(): void
    {
        $markers = '1 < 2 & *bold*';

        $this->assertSame(
            '<p>1 &lt; 2 &amp; <strong>bold</strong></p>',
            TemplateBodySerializer::markersToHtml($markers),
        );
    }

    #[Test]
    public function it_round_trips_markers_through_rich_editor_html(): void
    {
        $markers = "Hi *John*, you owe ₹{{2}}.\n_Really_ ~soon~! 🏋️\n\n*Bold _italic_* text";

        $html = TemplateBodySerializer::markersToHtml($markers);

        $this->assertSame($markers, TemplateBodySerializer::htmlToMarkers($html));
    }

    #[Test]
    public function it_handles_null_and_empty_values(): void
    {
        $this->assertSame('', TemplateBodySerializer::htmlToMarkers(null));
        $this->assertSame('', TemplateBodySerializer::htmlToMarkers(''));
        $this->assertSame('', TemplateBodySerializer::markersToHtml(null));
        $this->assertSame('', TemplateBodySerializer::markersToHtml(''));
    }
}
