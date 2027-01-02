<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Services\WhatsApp\TemplateMediaStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateMediaStorageTest extends TestCase
{
    #[Test]
    public function media_disk_is_config_driven_and_defaults_to_public_with_public_visibility(): void
    {
        $this->assertSame('public', config('whatsapp.template_media_disk'));
        $this->assertSame('public', TemplateMediaStorage::diskName());
        $this->assertSame('public', TemplateMediaStorage::visibility());
        $this->assertSame('public', config('filesystems.disks.public.visibility'));

        config(['whatsapp.template_media_disk' => 's3']);

        $this->assertSame('s3', TemplateMediaStorage::diskName());
    }

    #[Test]
    public function public_url_uses_the_configured_disk_and_carries_a_file_extension(): void
    {
        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);

        $url = TemplateMediaStorage::publicUrl('whatsapp-templates/header.png');

        $this->assertSame('https://cdn.example.test/storage/whatsapp-templates/header.png', $url);
        $this->assertSame('https', parse_url((string) $url, PHP_URL_SCHEME));
        $this->assertSame('png', pathinfo((string) parse_url((string) $url, PHP_URL_PATH), PATHINFO_EXTENSION));
        $this->assertTrue(TemplateMediaStorage::diskHasPublicVisibility());
        $this->assertNull(TemplateMediaStorage::publicUrl(null));
    }

    #[Test]
    public function metadata_for_an_existing_stored_file_comes_from_the_disk(): void
    {
        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);

        $file = UploadedFile::fake()->image('photo.jpg', 20, 20);
        $contents = (string) file_get_contents($file->getRealPath());
        Storage::disk('public')->put('whatsapp-templates/header-ulid.jpg', $contents);

        $metadata = TemplateMediaStorage::metadataForPath('whatsapp-templates/header-ulid.jpg', 'photo.jpg');

        $this->assertTrue($metadata['exists']);
        $this->assertSame('photo.jpg', $metadata['media_filename']);
        $this->assertSame('image/jpeg', $metadata['media_mime']);
        $this->assertSame(strlen($contents), $metadata['media_size']);
    }

    #[Test]
    public function metadata_for_a_missing_file_reports_absence_and_falls_back_to_the_path_basename(): void
    {
        Storage::fake('public', [
            'url' => 'https://cdn.example.test/storage',
            'visibility' => 'public',
        ]);

        $metadata = TemplateMediaStorage::metadataForPath('whatsapp-templates/missing.png', null);

        $this->assertFalse($metadata['exists']);
        $this->assertSame('missing.png', $metadata['media_filename']);
        $this->assertNull($metadata['media_mime']);
        $this->assertNull($metadata['media_size']);
    }

    #[Test]
    public function media_limits_match_the_provider_intersection(): void
    {
        $this->assertSame(5 * 1024 * 1024, TemplateMediaStorage::maxBytesFor('image'));
        $this->assertSame(16 * 1024 * 1024, TemplateMediaStorage::maxBytesFor('document'));
        $this->assertSame(['image/jpeg', 'image/png'], TemplateMediaStorage::allowedMimeTypesFor('image'));
        $this->assertSame(['jpg', 'jpeg', 'png'], TemplateMediaStorage::allowedExtensionsFor('image'));
        $this->assertSame(['application/pdf'], TemplateMediaStorage::allowedMimeTypesFor('document'));
        $this->assertSame(['pdf'], TemplateMediaStorage::allowedExtensionsFor('document'));
        $this->assertTrue(TemplateMediaStorage::mimeMatchesExtension('image/jpeg', 'jpg', 'image'));
        $this->assertTrue(TemplateMediaStorage::mimeMatchesExtension('image/jpeg', 'jpeg', 'image'));
        $this->assertTrue(TemplateMediaStorage::mimeMatchesExtension('image/png', 'png', 'image'));
        $this->assertFalse(TemplateMediaStorage::mimeMatchesExtension('image/png', 'jpg', 'image'));
        $this->assertTrue(TemplateMediaStorage::mimeMatchesExtension('application/pdf', 'pdf', 'document'));
        $this->assertFalse(TemplateMediaStorage::mimeMatchesExtension('application/pdf', 'png', 'document'));
    }
}
