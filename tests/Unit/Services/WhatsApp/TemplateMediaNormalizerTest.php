<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Services\WhatsApp\TemplateContentNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateMediaNormalizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);
    }

    #[Test]
    public function it_clears_media_for_none_and_text_modalities(): void
    {
        foreach ([WhatsAppTemplateHeaderTypeEnum::NONE->value, WhatsAppTemplateHeaderTypeEnum::TEXT->value] as $modality) {
            $normalized = TemplateContentNormalizer::normalize([
                'body' => 'Hello',
                'header_type' => $modality,
                'header_text' => $modality === 'text' ? 'Header' : null,
                'media_path' => 'whatsapp-templates/header.png',
                'media_filename' => 'header.png',
                'media_mime' => 'image/png',
                'media_size' => 1024,
            ]);

            $this->assertNull($normalized['media_path']);
            $this->assertNull($normalized['media_filename']);
            $this->assertNull($normalized['media_mime']);
            $this->assertNull($normalized['media_size']);
        }
    }

    #[Test]
    public function it_keeps_media_for_image_and_document_modalities_and_derives_metadata_from_the_stored_file(): void
    {
        $file = UploadedFile::fake()->image('photo.jpg', 20, 20);
        $contents = (string) file_get_contents($file->getRealPath());
        Storage::disk('public')->put('whatsapp-templates/header-ulid.jpg', $contents);

        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'media_path' => 'whatsapp-templates/header-ulid.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'application/octet-stream',
            'media_size' => 1,
        ]);

        $this->assertSame('whatsapp-templates/header-ulid.jpg', $normalized['media_path']);
        $this->assertSame('photo.jpg', $normalized['media_filename']);
        $this->assertSame('image/jpeg', $normalized['media_mime']);
        $this->assertSame(strlen($contents), $normalized['media_size']);

        $document = TemplateContentNormalizer::normalizeHeader([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
            'media_path' => 'whatsapp-templates/brochure.pdf',
            'media_filename' => 'brochure.pdf',
            'media_mime' => 'application/pdf',
            'media_size' => 4096,
        ]);

        $this->assertSame('whatsapp-templates/brochure.pdf', $document['media_path']);
        $this->assertSame('brochure.pdf', $document['media_filename']);
        $this->assertSame('application/pdf', $document['media_mime']);
        $this->assertSame(4096, $document['media_size']);
    }

    #[Test]
    public function it_supplies_a_default_filename_from_the_path_when_missing(): void
    {
        $normalized = TemplateContentNormalizer::normalize([
            'body' => 'Hello',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
            'media_path' => 'whatsapp-templates/brochure-ulid.pdf',
            'media_mime' => 'application/pdf',
            'media_size' => 2048,
        ]);

        $this->assertSame('brochure-ulid.pdf', $normalized['media_filename']);
        $this->assertSame('application/pdf', $normalized['media_mime']);
        $this->assertSame(2048, $normalized['media_size']);
    }
}
