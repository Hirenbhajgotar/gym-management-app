<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsApp\TemplateMediaStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateMediaValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.disks.public.url' => 'https://cdn.example.test/storage',
            'filesystems.disks.public.visibility' => 'public',
        ]);
        Storage::forgetDisk('public');
    }

    #[Test]
    public function image_and_document_media_metadata_within_limits_are_accepted(): void
    {
        $this->assertSame([], TemplateContentValidator::mediaErrors(
            WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'whatsapp-templates/header.png',
            'header.png',
            'image/png',
            TemplateMediaStorage::IMAGE_MAX_BYTES,
        ));

        foreach ([['photo.jpg', 'image/jpeg'], ['photo.jpeg', 'image/jpeg'], ['photo.png', 'image/png']] as [$filename, $mime]) {
            $this->assertSame([], TemplateContentValidator::mediaErrors(
                'image',
                'whatsapp-templates/' . $filename,
                $filename,
                $mime,
                1024,
            ));
        }

        $this->assertSame([], TemplateContentValidator::mediaErrors(
            WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value,
            'whatsapp-templates/brochure.pdf',
            'brochure.pdf',
            'application/pdf',
            TemplateMediaStorage::DOCUMENT_MAX_BYTES,
        ));
    }

    #[Test]
    public function none_and_text_modalities_require_media_to_be_cleared(): void
    {
        foreach ([WhatsAppTemplateHeaderTypeEnum::NONE->value, WhatsAppTemplateHeaderTypeEnum::TEXT->value] as $modality) {
            $errors = TemplateContentValidator::mediaErrors(
                $modality,
                'whatsapp-templates/header.png',
                'header.png',
                'image/png',
                1024,
            );

            $this->assertSame([TemplateContentValidator::MEDIA_NOT_ALLOWED_MESSAGE], $errors['media_path'] ?? []);
        }

        $this->assertSame([], TemplateContentValidator::mediaErrors('none', null, null, null, null));
        $this->assertSame([], TemplateContentValidator::mediaErrors('text', null, null, null, null));
    }

    #[Test]
    public function image_and_document_modalities_require_a_media_file(): void
    {
        foreach ([WhatsAppTemplateHeaderTypeEnum::IMAGE->value, WhatsAppTemplateHeaderTypeEnum::DOCUMENT->value] as $modality) {
            $errors = TemplateContentValidator::mediaErrors($modality, null, null, null, null);

            $this->assertSame([TemplateContentValidator::MEDIA_REQUIRED_MESSAGE], $errors['media_path'] ?? []);
        }
    }

    /**
     * @return array<string, array{modality: string, filename: string, mime: string, expected: string}>
     */
    public static function invalidMimeOrExtensionCases(): array
    {
        return [
            'gif image' => [
                'modality' => 'image',
                'filename' => 'photo.gif',
                'mime' => 'image/gif',
                'expected' => TemplateContentValidator::IMAGE_INVALID_MIME_MESSAGE,
            ],
            'pdf in image' => [
                'modality' => 'image',
                'filename' => 'photo.pdf',
                'mime' => 'application/pdf',
                'expected' => TemplateContentValidator::IMAGE_INVALID_MIME_MESSAGE,
            ],
            'png in document' => [
                'modality' => 'document',
                'filename' => 'brochure.png',
                'mime' => 'image/png',
                'expected' => TemplateContentValidator::DOCUMENT_INVALID_MIME_MESSAGE,
            ],
            'svg in document' => [
                'modality' => 'document',
                'filename' => 'brochure.svg',
                'mime' => 'image/svg+xml',
                'expected' => TemplateContentValidator::DOCUMENT_INVALID_MIME_MESSAGE,
            ],
        ];
    }

    #[Test]
    #[DataProvider('invalidMimeOrExtensionCases')]
    public function it_rejects_media_mime_types_outside_the_provider_intersection(
        string $modality,
        string $filename,
        string $mime,
        string $expected,
    ): void {
        $errors = TemplateContentValidator::mediaErrors(
            $modality,
            'whatsapp-templates/' . $filename,
            $filename,
            $mime,
            1024,
        );

        $this->assertContains($expected, $errors['media_mime'] ?? []);
    }

    #[Test]
    public function it_rejects_disallowed_extensions_on_the_media_path_and_filename(): void
    {
        $imageErrors = TemplateContentValidator::mediaErrors(
            'image',
            'whatsapp-templates/header.php',
            'header.php',
            'image/png',
            1024,
        );

        $this->assertContains(TemplateContentValidator::IMAGE_INVALID_EXTENSION_MESSAGE, $imageErrors['media_path'] ?? []);
        $this->assertContains(TemplateContentValidator::IMAGE_INVALID_EXTENSION_MESSAGE, $imageErrors['media_filename'] ?? []);

        $documentErrors = TemplateContentValidator::mediaErrors(
            'document',
            'whatsapp-templates/header.jpg',
            'header.jpg',
            'application/pdf',
            1024,
        );

        $this->assertContains(TemplateContentValidator::DOCUMENT_INVALID_EXTENSION_MESSAGE, $documentErrors['media_path'] ?? []);
        $this->assertContains(TemplateContentValidator::DOCUMENT_INVALID_EXTENSION_MESSAGE, $documentErrors['media_filename'] ?? []);
    }

    #[Test]
    public function it_rejects_a_mime_type_that_does_not_match_the_extension(): void
    {
        $errors = TemplateContentValidator::mediaErrors(
            'image',
            'whatsapp-templates/photo.jpg',
            'photo.jpg',
            'image/png',
            1024,
        );

        $this->assertSame([TemplateContentValidator::MEDIA_MIME_EXTENSION_MISMATCH_MESSAGE], $errors['media_mime'] ?? []);
    }

    #[Test]
    public function it_rejects_missing_metadata_fields(): void
    {
        $errors = TemplateContentValidator::mediaErrors('image', 'whatsapp-templates/photo.jpg', null, null, null);

        $this->assertSame([TemplateContentValidator::MEDIA_FILENAME_REQUIRED_MESSAGE], $errors['media_filename'] ?? []);
        $this->assertSame([TemplateContentValidator::MEDIA_MIME_REQUIRED_MESSAGE], $errors['media_mime'] ?? []);
        $this->assertSame([TemplateContentValidator::MEDIA_SIZE_REQUIRED_MESSAGE], $errors['media_size'] ?? []);
    }

    #[Test]
    public function it_rejects_files_over_the_modality_size_limit(): void
    {
        $imageErrors = TemplateContentValidator::mediaErrors(
            'image',
            'whatsapp-templates/photo.jpg',
            'photo.jpg',
            'image/jpeg',
            TemplateMediaStorage::IMAGE_MAX_BYTES + 1,
        );

        $this->assertSame([TemplateContentValidator::IMAGE_TOO_LARGE_MESSAGE], $imageErrors['media_size'] ?? []);

        $documentErrors = TemplateContentValidator::mediaErrors(
            'document',
            'whatsapp-templates/brochure.pdf',
            'brochure.pdf',
            'application/pdf',
            TemplateMediaStorage::DOCUMENT_MAX_BYTES + 1,
        );

        $this->assertSame([TemplateContentValidator::DOCUMENT_TOO_LARGE_MESSAGE], $documentErrors['media_size'] ?? []);
    }

    #[Test]
    public function it_rejects_non_positive_media_sizes(): void
    {
        foreach ([0, -1] as $size) {
            $errors = TemplateContentValidator::mediaErrors(
                'image',
                'whatsapp-templates/photo.jpg',
                'photo.jpg',
                'image/jpeg',
                $size,
            );

            $this->assertSame([TemplateContentValidator::MEDIA_SIZE_INVALID_MESSAGE], $errors['media_size'] ?? []);
        }
    }

    #[Test]
    public function it_requires_the_public_url_to_use_https_with_an_extension_and_public_disk_visibility(): void
    {
        config([
            'filesystems.disks.public.url' => 'http://cdn.example.test/storage',
            'filesystems.disks.public.visibility' => 'public',
        ]);
        Storage::forgetDisk('public');

        $errors = TemplateContentValidator::mediaErrors(
            'image',
            'whatsapp-templates/photo.jpg',
            'photo.jpg',
            'image/jpeg',
            1024,
        );

        $this->assertContains(TemplateContentValidator::MEDIA_URL_NOT_HTTPS_MESSAGE, $errors['media_path'] ?? []);

        config([
            'filesystems.disks.public.url' => 'https://cdn.example.test/storage',
            'filesystems.disks.public.visibility' => 'private',
        ]);
        Storage::forgetDisk('public');

        $errors = TemplateContentValidator::mediaErrors(
            'image',
            'whatsapp-templates/photo.jpg',
            'photo.jpg',
            'image/jpeg',
            1024,
        );

        $this->assertContains(TemplateContentValidator::MEDIA_DISK_NOT_PUBLIC_MESSAGE, $errors['media_path'] ?? []);

        config([
            'filesystems.disks.public.url' => 'https://cdn.example.test/storage',
            'filesystems.disks.public.visibility' => 'public',
        ]);
        Storage::forgetDisk('public');

        $errors = TemplateContentValidator::mediaErrors(
            'image',
            'whatsapp-templates/photo',
            'photo',
            'image/jpeg',
            1024,
        );

        $this->assertContains(TemplateContentValidator::MEDIA_URL_NO_EXTENSION_MESSAGE, $errors['media_path'] ?? []);
    }

    #[Test]
    public function uploaded_image_files_are_validated_beyond_the_upload_control(): void
    {
        $this->assertSame([], TemplateContentValidator::mediaUploadErrors(
            'image',
            UploadedFile::fake()->image('photo.jpg', 100, 100),
        ));

        $this->assertSame([], TemplateContentValidator::mediaUploadErrors(
            'image',
            UploadedFile::fake()->image('photo.png', 100, 100),
        ));

        $gif = UploadedFile::fake()->image('photo.gif', 100, 100);
        $this->assertContains(
            TemplateContentValidator::IMAGE_INVALID_MIME_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('image', $gif)['media_path'] ?? [],
        );

        $tooBig = UploadedFile::fake()->image('big.jpg', 10, 10)->size(5121);
        $this->assertContains(
            TemplateContentValidator::IMAGE_TOO_LARGE_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('image', $tooBig)['media_path'] ?? [],
        );

        $tooWide = UploadedFile::fake()->image('wide.jpg', 4097, 10);
        $this->assertContains(
            TemplateContentValidator::IMAGE_INVALID_DIMENSIONS_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('image', $tooWide)['media_path'] ?? [],
        );

        $fakeJpeg = UploadedFile::fake()->create('photo.jpg', 10, 'image/jpeg');
        $this->assertContains(
            TemplateContentValidator::IMAGE_INVALID_CONTENT_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('image', $fakeJpeg)['media_path'] ?? [],
        );
    }

    #[Test]
    public function uploaded_document_files_are_validated_beyond_the_upload_control(): void
    {
        $pdf = UploadedFile::fake()->createWithContent(
            'brochure.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF\n",
        );

        $this->assertSame([], TemplateContentValidator::mediaUploadErrors('document', $pdf));

        $png = UploadedFile::fake()->image('brochure.png', 10, 10);
        $this->assertContains(
            TemplateContentValidator::DOCUMENT_INVALID_MIME_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('document', $png)['media_path'] ?? [],
        );

        $tooBig = UploadedFile::fake()->create('brochure.pdf', 16 * 1024 + 1, 'application/pdf');
        $this->assertContains(
            TemplateContentValidator::DOCUMENT_TOO_LARGE_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('document', $tooBig)['media_path'] ?? [],
        );

        $disguised = UploadedFile::fake()->createWithContent('evil.pdf', 'not a pdf')->mimeType('text/plain');
        $this->assertContains(
            TemplateContentValidator::DOCUMENT_INVALID_MIME_MESSAGE,
            TemplateContentValidator::mediaUploadErrors('document', $disguised)['media_path'] ?? [],
        );
    }

    #[Test]
    public function the_upload_validation_rule_fails_with_the_shared_messages(): void
    {
        $validator = Validator::make(
            ['media_path' => UploadedFile::fake()->image('photo.gif', 10, 10)],
            ['media_path' => [TemplateContentValidator::mediaUploadValidationRule('image')]],
        );

        $this->assertTrue($validator->fails());
        $this->assertContains(
            TemplateContentValidator::IMAGE_INVALID_MIME_MESSAGE,
            $validator->errors()->get('media_path'),
        );
    }

    #[Test]
    public function assert_content_data_enforces_media_rules_for_tampered_state(): void
    {
        try {
            TemplateContentValidator::assertContentData([
                'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
                'media_path' => 'whatsapp-templates/header.gif',
                'media_filename' => 'header.gif',
                'media_mime' => 'image/gif',
                'media_size' => 1024,
            ], WhatsAppProviderTypeEnum::WABA->value);

            $this->fail('Tampered media state should throw a ValidationException.');
        } catch (ValidationException $exception) {
            $this->assertContains(
                TemplateContentValidator::IMAGE_INVALID_MIME_MESSAGE,
                $exception->errors()['media_mime'] ?? [],
            );
        }
    }

    #[Test]
    public function assert_template_valid_rejects_a_tampered_stored_media_row(): void
    {
        $template = new WhatsAppTemplate([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE,
            'media_path' => 'whatsapp-templates/header.png',
            'media_filename' => 'header.png',
            'media_mime' => 'image/png',
            'media_size' => TemplateMediaStorage::IMAGE_MAX_BYTES + 1,
        ]);

        $this->expectException(ValidationException::class);

        TemplateContentValidator::assertTemplateValid($template, WhatsAppProviderTypeEnum::WABA->value);
    }

    #[Test]
    public function assert_template_valid_rejects_media_left_on_a_none_header(): void
    {
        $template = new WhatsAppTemplate([
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'media_path' => 'whatsapp-templates/header.png',
            'media_filename' => 'header.png',
            'media_mime' => 'image/png',
            'media_size' => 1024,
        ]);

        $this->expectException(ValidationException::class);

        TemplateContentValidator::assertTemplateValid($template, WhatsAppProviderTypeEnum::WABA->value);
    }
}
