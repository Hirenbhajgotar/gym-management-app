<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\Reports\ReportExportPayload;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Stores a generated report file and sends a signed download link.
 *
 * Binary bytes must never be returned from a Livewire action: Livewire
 * JSON-encodes the response and fails on the file byte stream.
 */
class ReportExportDownloadService
{
    /** @var list<string> Directories holding signed-link export files. */
    private const EXPORT_DIRECTORIES = ['staff-attendance-exports', 'report-exports'];

    private const SIGNED_URL_TTL_MINUTES = 30;

    private const STALE_AFTER_DAYS = 1;

    public function send(ReportExportPayload $export): void
    {
        $this->pruneStaleExports();

        $extension = strtolower((string) pathinfo($export->filename, PATHINFO_EXTENSION));
        $path = 'report-exports/' . Str::uuid()->toString() . ($extension !== '' ? '.' . $extension : '');

        Storage::disk('local')->put($path, $export->content);

        $url = URL::temporarySignedRoute(
            'reports.exports.download',
            now()->addMinutes(self::SIGNED_URL_TTL_MINUTES),
            ['path' => $path, 'name' => basename($export->filename)],
        );

        Notification::make()
            ->title($export->title)
            ->body('Your report is ready. Use the link below to download it.')
            ->success()
            ->actions([
                NotificationAction::make('download')
                    ->label('Download')
                    ->url($url, shouldOpenInNewTab: true)
                    ->markAsRead(),
            ])
            ->send();
    }

    /**
     * Resolve the download content type from the exported filename.
     */
    public static function mimeType(string $filename): string
    {
        return match (strtolower((string) pathinfo($filename, PATHINFO_EXTENSION))) {
            'csv' => 'text/csv; charset=UTF-8',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/pdf',
        };
    }

    /**
     * Delete stored exports older than one day so expired links do not
     * accumulate files forever. The download route still deletes a file once
     * its signed link is actually used.
     */
    public function pruneStaleExports(): void
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDays(self::STALE_AFTER_DAYS)->getTimestamp();

        foreach (self::EXPORT_DIRECTORIES as $directory) {
            foreach ($disk->allFiles($directory) as $path) {
                if ($disk->lastModified($path) < $cutoff) {
                    $disk->delete($path);
                }
            }
        }
    }
}
