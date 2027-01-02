<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplatePreviewRenderer;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplatePreviewRendererTest extends TestCase
{
    #[Test]
    public function it_renders_canonical_markers_as_styled_html_with_emoji_and_newlines(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'none',
            'body' => "Hi *John*,\n_Remember_ your ~payment~ today! 💪",
        ]);

        $this->assertSame(
            'Hi <strong>John</strong>,<br><em>Remember</em> your <del>payment</del> today! 💪',
            $preview['body_html'],
        );
        $this->assertTrue($preview['has_body']);
        $this->assertTrue($preview['has_content']);
    }

    #[Test]
    public function it_resolves_body_and_header_sample_values_independently(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'text',
            'header_text' => 'Reminder for {{1}}',
            'body' => 'Hi {{1}}, pay {{2}} to {{1}}.',
            'variable_placeholder' => [
                'header' => [
                    1 => ['example' => 'Header Person'],
                ],
                'body' => [
                    1 => ['example' => 'Body Person'],
                    2 => ['example' => '₹499'],
                ],
            ],
        ]);

        $this->assertSame('Reminder for Header Person', $preview['header']['text_html']);
        $this->assertSame('Hi Body Person, pay ₹499 to Body Person.', $preview['body_html']);
        $this->assertSame(['{{1}}' => 'Header Person'], $preview['header_samples']);
        $this->assertSame(['{{1}}' => 'Body Person', '{{2}}' => '₹499'], $preview['body_samples']);
    }

    #[Test]
    public function it_falls_back_to_placeholder_then_default_samples(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'none',
            'body' => 'Hi {{1}}, welcome to {{2}}, pay {{3}}.',
            'variable_placeholder' => [
                'body' => [
                    1 => ['example' => '', 'placeholder' => 'Member Label'],
                    3 => ['example' => 'Explicit Amount'],
                ],
            ],
        ]);

        $this->assertSame(
            'Hi Member Label, welcome to FitZone Gym, pay Explicit Amount.',
            $preview['body_html'],
        );
    }

    #[Test]
    public function it_escapes_html_text_and_sample_values_while_formatting_markers(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'none',
            'body' => '1 < 2 & *bold* {{1}}',
            'variable_placeholder' => [
                'body' => [
                    1 => ['example' => '<script>alert(1)</script>'],
                ],
            ],
        ]);

        $this->assertSame(
            '1 &lt; 2 &amp; <strong>bold</strong> &lt;script&gt;alert(1)&lt;/script&gt;',
            $preview['body_html'],
        );
    }

    #[Test]
    public function it_builds_text_header_with_resolved_samples(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'text',
            'header_text' => 'Payment for {{1}}',
            'body' => 'Body text.',
            'variable_placeholder' => [
                'header' => [
                    1 => ['placeholder' => 'Member Name'],
                ],
            ],
        ]);

        $this->assertNotNull($preview['header']);
        $this->assertSame('text', $preview['header']['kind']);
        $this->assertSame('Payment for Member Name', $preview['header']['text_html']);
        $this->assertNull($preview['header']['media']);
        $this->assertTrue($preview['has_header']);
    }

    #[Test]
    public function it_builds_an_image_thumbnail_descriptor_for_image_headers(): void
    {
        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);

        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'image',
            'body' => 'Photo body.',
            'media_path' => 'whatsapp-templates/photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 2048,
        ]);

        $this->assertSame('image', $preview['header']['kind']);
        $this->assertTrue($preview['header']['media']['is_image']);
        $this->assertSame(
            'https://cdn.example.test/storage/whatsapp-templates/photo.jpg',
            $preview['header']['media']['url'],
        );
        $this->assertSame('photo.jpg', $preview['header']['media']['filename']);
        $this->assertSame('image/jpeg', $preview['header']['media']['mime']);
        $this->assertSame(2048, $preview['header']['media']['size']);
    }

    #[Test]
    public function it_builds_a_document_badge_descriptor_for_document_headers(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'document',
            'body' => 'Document body.',
            'media_path' => 'whatsapp-templates/brochure.pdf',
            'media_filename' => 'brochure.pdf',
            'media_mime' => 'application/pdf',
        ]);

        $this->assertSame('document', $preview['header']['kind']);
        $this->assertFalse($preview['header']['media']['is_image']);
        $this->assertSame('brochure.pdf', $preview['header']['media']['filename']);
        $this->assertSame('application/pdf', $preview['header']['media']['mime']);
    }

    #[Test]
    public function it_keeps_a_media_header_visible_before_a_file_is_selected(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'image',
            'body' => 'Body text.',
        ]);

        $this->assertNotNull($preview['header']);
        $this->assertSame('image', $preview['header']['kind']);
        $this->assertNull($preview['header']['media']['url']);
        $this->assertNull($preview['header']['media']['filename']);
        $this->assertTrue($preview['has_header']);
    }

    #[Test]
    public function it_includes_footer_and_empty_state_flags(): void
    {
        $preview = TemplatePreviewRenderer::forData([
            'header_type' => 'none',
            'body' => 'Hello there.',
            'footer' => 'Reply STOP to opt out',
        ]);

        $this->assertSame('Reply STOP to opt out', $preview['footer']);
        $this->assertTrue($preview['has_footer']);
        $this->assertTrue($preview['has_content']);

        $empty = TemplatePreviewRenderer::forData([
            'header_type' => 'none',
            'body' => '',
            'footer' => '   ',
        ]);

        $this->assertFalse($empty['has_content']);
        $this->assertFalse($empty['has_body']);
        $this->assertFalse($empty['has_header']);
        $this->assertFalse($empty['has_footer']);
        $this->assertNull($empty['footer']);
    }

    #[Test]
    public function it_builds_preview_data_from_a_template_model(): void
    {
        $template = new WhatsAppTemplate([
            'id' => 501,
            'name' => 'preview_model',
            'display_name' => 'Preview Model',
            'body' => 'Hi *{{1}}*, your ~payment~ is due.',
            'category' => TemplateCategoryEnum::UTILITY,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Hello {{1}}',
            'footer' => 'Powered by FitZone',
            'variable_placeholder' => [
                'header' => [
                    1 => ['example' => 'Header Name'],
                ],
                'body' => [
                    1 => ['example' => 'Riya Kapoor'],
                ],
            ],
        ]);

        $preview = TemplatePreviewRenderer::forTemplate($template);

        $this->assertSame('Hello Header Name', $preview['header']['text_html']);
        $this->assertSame('Hi <strong>Riya Kapoor</strong>, your <del>payment</del> is due.', $preview['body_html']);
        $this->assertSame('Powered by FitZone', $preview['footer']);
    }
}
