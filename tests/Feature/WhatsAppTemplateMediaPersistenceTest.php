<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsApp\TemplateMediaStorage;
use App\Services\WhatsAppTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateMediaPersistenceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplateService $templateService;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.disks.public.url' => 'https://cdn.example.test/storage',
            'filesystems.disks.public.visibility' => 'public',
        ]);
        Storage::forgetDisk('public');

        $this->gym = Gym::factory()->create();
        $this->templateService = resolve(WhatsAppTemplateService::class);
    }

    #[Test]
    public function schema_has_nullable_media_columns(): void
    {
        foreach (['media_path', 'media_filename', 'media_mime', 'media_size'] as $column) {
            /** @var object{data_type: string, column_type: string, is_nullable: string}|null $info */
            $info = DB::selectOne(
                'SELECT data_type AS data_type, column_type AS column_type, is_nullable AS is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
                ['whatsapp_templates', $column],
            );

            $this->assertNotNull($info, "Column {$column} should exist.");
            $this->assertStringNotContainsString('enum', strtolower($info->column_type));
            $this->assertSame('YES', $info->is_nullable);
        }
    }

    #[Test]
    public function create_template_dto_persists_image_media_metadata(): void
    {
        $dto = CreateTemplateData::fromArray([
            'name' => 'image_header_reminder',
            'display_name' => 'Image Header Reminder',
            'body' => 'Hi {{1}}, check this out.',
            'category' => 'utility',
            'language' => 'en_US',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'media_path' => 'whatsapp-templates/header-photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 204800,
        ]);

        $this->assertSame('whatsapp-templates/header-photo.jpg', $dto->toArray()['media_path']);
        $this->assertSame('photo.jpg', $dto->toArray()['media_filename']);
        $this->assertSame('image/jpeg', $dto->toArray()['media_mime']);
        $this->assertSame(204800, $dto->toArray()['media_size']);

        $template = $this->templateService->createTemplate($this->gym->id, $dto);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::IMAGE, $template->header_type);
        $this->assertSame('whatsapp-templates/header-photo.jpg', $template->media_path);
        $this->assertSame('photo.jpg', $template->media_filename);
        $this->assertSame('image/jpeg', $template->media_mime);
        $this->assertSame(204800, $template->media_size);
        $this->assertSame('https://cdn.example.test/storage/whatsapp-templates/header-photo.jpg', $template->mediaPublicUrl());
    }

    #[Test]
    public function create_template_dto_persists_document_media_metadata(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'document_header_notice',
            'display_name' => 'Document Header Notice',
            'body' => 'Please see the attached notice.',
            'category' => 'utility',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
            'media_path' => 'whatsapp-templates/notice-ulid.pdf',
            'media_filename' => 'notice.pdf',
            'media_mime' => 'application/pdf',
            'media_size' => 1048576,
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::DOCUMENT, $template->header_type);
        $this->assertSame('whatsapp-templates/notice-ulid.pdf', $template->media_path);
        $this->assertSame('notice.pdf', $template->media_filename);
        $this->assertSame('application/pdf', $template->media_mime);
        $this->assertSame(1048576, $template->media_size);
    }

    #[Test]
    public function update_template_dto_clears_media_when_modality_becomes_none_or_text(): void
    {
        $template = $this->createImageTemplate();

        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Updated header',
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $updated?->header_type);
        $this->assertNull($updated?->media_path);
        $this->assertNull($updated?->media_filename);
        $this->assertNull($updated?->media_mime);
        $this->assertNull($updated?->media_size);

        $updatedAgain = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE->value,
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::NONE, $updatedAgain?->header_type);
        $this->assertNull($updatedAgain?->media_path);
        $this->assertNull($updatedAgain?->media_filename);
        $this->assertNull($updatedAgain?->media_mime);
        $this->assertNull($updatedAgain?->media_size);
    }

    #[Test]
    public function update_template_dto_replaces_media_and_keeps_it_when_unchanged(): void
    {
        $template = $this->createImageTemplate();

        $bodyUpdate = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'body' => 'Updated body text',
        ]));

        $this->assertSame('whatsapp-templates/header-photo.jpg', $bodyUpdate?->media_path);
        $this->assertSame('photo.jpg', $bodyUpdate?->media_filename);
        $this->assertSame('image/jpeg', $bodyUpdate?->media_mime);
        $this->assertSame(204800, $bodyUpdate?->media_size);

        $mediaUpdate = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
            'media_path' => 'whatsapp-templates/brochure-ulid.pdf',
            'media_filename' => 'brochure.pdf',
            'media_mime' => 'application/pdf',
            'media_size' => 4096,
        ]));

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::DOCUMENT, $mediaUpdate?->header_type);
        $this->assertSame('whatsapp-templates/brochure-ulid.pdf', $mediaUpdate?->media_path);
        $this->assertSame('brochure.pdf', $mediaUpdate?->media_filename);
        $this->assertSame('application/pdf', $mediaUpdate?->media_mime);
        $this->assertSame(4096, $mediaUpdate?->media_size);
    }

    #[Test]
    public function service_rejects_missing_media_for_image_and_document_modalities(): void
    {
        foreach ([WhatsAppTemplateHeaderTypeEnum::IMAGE->value, WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value] as $modality) {
            try {
                $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                    'name' => 'missing_media_' . $modality,
                    'display_name' => 'Missing Media',
                    'body' => 'Body text',
                    'category' => 'utility',
                    'header_type' => $modality,
                ]));

                $this->fail('Missing media should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    [TemplateContentValidator::MEDIA_REQUIRED_MESSAGE],
                    $exception->errors()['media_path'] ?? [],
                );
            }
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'missing_media_image',
        ]);
    }

    /**
     * @return array<string, array{modality: string, mediaPath: string, mediaFilename: string, mediaMime: string, mediaSize: int, errorField: string, message: string}>
     */
    public static function invalidMediaCases(): array
    {
        return [
            'invalid image mime' => [
                'modality' => 'image',
                'mediaPath' => 'whatsapp-templates/header.gif',
                'mediaFilename' => 'header.gif',
                'mediaMime' => 'image/gif',
                'mediaSize' => 1024,
                'errorField' => 'media_mime',
                'message' => TemplateContentValidator::IMAGE_INVALID_MIME_MESSAGE,
            ],
            'invalid image extension' => [
                'modality' => 'image',
                'mediaPath' => 'whatsapp-templates/header.php',
                'mediaFilename' => 'header.php',
                'mediaMime' => 'image/png',
                'mediaSize' => 1024,
                'errorField' => 'media_path',
                'message' => TemplateContentValidator::IMAGE_INVALID_EXTENSION_MESSAGE,
            ],
            'image too large' => [
                'modality' => 'image',
                'mediaPath' => 'whatsapp-templates/header.png',
                'mediaFilename' => 'header.png',
                'mediaMime' => 'image/png',
                'mediaSize' => TemplateMediaStorage::IMAGE_MAX_BYTES + 1,
                'errorField' => 'media_size',
                'message' => TemplateContentValidator::IMAGE_TOO_LARGE_MESSAGE,
            ],
            'invalid document mime' => [
                'modality' => 'document',
                'mediaPath' => 'whatsapp-templates/header.pdf',
                'mediaFilename' => 'header.pdf',
                'mediaMime' => 'image/png',
                'mediaSize' => 1024,
                'errorField' => 'media_mime',
                'message' => TemplateContentValidator::DOCUMENT_INVALID_MIME_MESSAGE,
            ],
            'invalid document extension' => [
                'modality' => 'document',
                'mediaPath' => 'whatsapp-templates/header.exe',
                'mediaFilename' => 'header.exe',
                'mediaMime' => 'application/pdf',
                'mediaSize' => 1024,
                'errorField' => 'media_path',
                'message' => TemplateContentValidator::DOCUMENT_INVALID_EXTENSION_MESSAGE,
            ],
            'document too large' => [
                'modality' => 'document',
                'mediaPath' => 'whatsapp-templates/header.pdf',
                'mediaFilename' => 'header.pdf',
                'mediaMime' => 'application/pdf',
                'mediaSize' => TemplateMediaStorage::DOCUMENT_MAX_BYTES + 1,
                'errorField' => 'media_size',
                'message' => TemplateContentValidator::DOCUMENT_TOO_LARGE_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidMediaCases')]
    public function service_rejects_invalid_media_metadata(
        string $modality,
        string $mediaPath,
        string $mediaFilename,
        string $mediaMime,
        int $mediaSize,
        string $errorField,
        string $message,
    ): void {
        try {
            $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
                'name' => 'invalid_media',
                'display_name' => 'Invalid Media',
                'body' => 'Body text',
                'category' => 'utility',
                'header_type' => $modality,
                'media_path' => $mediaPath,
                'media_filename' => $mediaFilename,
                'media_mime' => $mediaMime,
                'media_size' => $mediaSize,
            ]));

            $this->fail('Invalid media metadata should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertContains($message, $exception->errors()[$errorField] ?? []);
        }

        $this->assertDatabaseMissing('whatsapp_templates', [
            'gym_id' => $this->gym->id,
            'name' => 'invalid_media',
        ]);
    }

    #[Test]
    public function service_rejects_tampered_update_to_image_modality_without_media(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'text_to_image_tamper',
            'display_name' => 'Text To Image Tamper',
            'body' => 'Body text',
            'category' => 'utility',
            'header_type' => 'text',
            'header_text' => 'Hello',
        ]));

        try {
            $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            ]));

            $this->fail('Switching to image without a media file should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateContentValidator::MEDIA_REQUIRED_MESSAGE],
                $exception->errors()['media_path'] ?? [],
            );
        }

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $template->fresh()?->header_type);
    }

    #[Test]
    public function assert_template_valid_rejects_a_tampered_stored_media_row(): void
    {
        $template = WhatsAppTemplate::factory()->create([
            'gym_id' => $this->gym->id,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/evil.php',
            'media_filename' => 'evil.php',
            'media_mime' => 'image/jpeg',
            'media_size' => 1024,
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        $this->expectException(ValidationException::class);

        TemplateContentValidator::assertTemplateValid($template);
    }

    private function createImageTemplate(): WhatsAppTemplate
    {
        return $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'image_header_template',
            'display_name' => 'Image Header Template',
            'body' => 'Hello {{1}}',
            'category' => 'utility',
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'media_path' => 'whatsapp-templates/header-photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime' => 'image/jpeg',
            'media_size' => 204800,
        ]));
    }
}
