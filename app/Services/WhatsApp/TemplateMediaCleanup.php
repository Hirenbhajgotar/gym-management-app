<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\WhatsAppTemplate;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reference-counted cleanup for WhatsApp template header media files.
 *
 * A stored file is removed only when no live gym template or Default
 * blueprint still references its path. Shared blueprint media therefore
 * survives copy creation and is never deleted while another row uses it.
 */
final class TemplateMediaCleanup
{
    public static function release(?string $path, ?int $ignoringTemplateId = null): bool
    {
        if (! is_string($path) || trim($path) === '') {
            return false;
        }

        if (self::isReferenced($path, $ignoringTemplateId)) {
            return false;
        }

        try {
            $disk = TemplateMediaStorage::disk();

            if (! $disk->exists($path)) {
                return false;
            }

            return $disk->delete($path);
        } catch (Throwable $exception) {
            Log::warning('Failed to delete unreferenced WhatsApp template media file', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public static function isReferenced(string $path, ?int $ignoringTemplateId = null): bool
    {
        $query = WhatsAppTemplate::query()
            ->withoutGlobalScopesExcept([SoftDeletingScope::class])
            ->where('media_path', $path);

        if ($ignoringTemplateId !== null) {
            $query->where('id', '!=', $ignoringTemplateId);
        }

        return $query->exists();
    }
}
