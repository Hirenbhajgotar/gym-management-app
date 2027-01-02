<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Config-driven storage, public URL resolution, and MIME/size rules for
 * WhatsApp template header media.
 *
 * Only local storage and metadata are handled here; provider-specific handles
 * and URLs are generated at submit time and stored in provider_metadata.
 */
final class TemplateMediaStorage
{
    public const IMAGE_MAX_BYTES = 5 * 1024 * 1024;

    public const DOCUMENT_MAX_BYTES = 16 * 1024 * 1024;

    /**
     * @var array<string, array<string, list<string>>>
     */
    private const MIME_EXTENSIONS = [
        'image' => [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
        ],
        'document' => [
            'application/pdf' => ['pdf'],
        ],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const EXTENSIONS = [
        'image' => ['jpg', 'jpeg', 'png'],
        'document' => ['pdf'],
    ];

    public static function diskName(): string
    {
        $disk = config('whatsapp.template_media_disk', 'public');

        return is_string($disk) && $disk !== '' ? $disk : 'public';
    }

    public static function directory(): string
    {
        $directory = config('whatsapp.template_media_directory', 'whatsapp-templates');

        return is_string($directory) && $directory !== '' ? trim($directory, '/') : 'whatsapp-templates';
    }

    public static function visibility(): string
    {
        return 'public';
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    public static function diskHasPublicVisibility(): bool
    {
        return config('filesystems.disks.' . self::diskName() . '.visibility') === 'public';
    }

    public static function isMediaModality(string $modality): bool
    {
        return $modality === 'image' || $modality === 'document';
    }

    public static function maxBytesFor(string $modality): ?int
    {
        return match ($modality) {
            'image' => self::IMAGE_MAX_BYTES,
            'document' => self::DOCUMENT_MAX_BYTES,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function allowedMimeTypesFor(string $modality): array
    {
        return array_keys(self::MIME_EXTENSIONS[$modality] ?? []);
    }

    /**
     * @return list<string>
     */
    public static function allowedExtensionsFor(string $modality): array
    {
        return self::EXTENSIONS[$modality] ?? [];
    }

    public static function mimeMatchesExtension(string $mime, string $extension, string $modality): bool
    {
        $mime = strtolower(trim($mime));
        $extension = strtolower(trim($extension));

        if ($mime === '' || $extension === '') {
            return false;
        }

        $allowedExtensions = self::MIME_EXTENSIONS[$modality][$mime] ?? [];

        return in_array($extension, $allowedExtensions, true);
    }

    public static function publicUrl(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        try {
            $url = self::disk()->url($path);
        } catch (Throwable) {
            return null;
        }

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Resolve stored metadata from the configured disk when the file exists.
     * When the file is absent, existing metadata is preserved by the caller.
     *
     * @return array{exists: bool, media_filename: ?string, media_mime: ?string, media_size: ?int}
     */
    public static function metadataForPath(string $path, ?string $originalFilename = null): array
    {
        $filename = is_string($originalFilename) && trim($originalFilename) !== ''
            ? $originalFilename
            : basename($path);

        try {
            $disk = self::disk();

            if (! $disk->exists($path)) {
                return [
                    'exists' => false,
                    'media_filename' => $filename,
                    'media_mime' => null,
                    'media_size' => null,
                ];
            }

            $mime = $disk->mimeType($path);
            $size = $disk->size($path);
        } catch (Throwable) {
            return [
                'exists' => false,
                'media_filename' => $filename,
                'media_mime' => null,
                'media_size' => null,
            ];
        }

        return [
            'exists' => true,
            'media_filename' => $filename,
            'media_mime' => is_string($mime) && $mime !== '' ? strtolower($mime) : null,
            'media_size' => is_numeric($size) ? (int) $size : null,
        ];
    }
}
