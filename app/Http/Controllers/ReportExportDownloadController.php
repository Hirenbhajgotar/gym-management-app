<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\ReportExportDownloadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a stored report export outside the Livewire update request.
 *
 * Livewire serialises an action's return value as JSON, so report bytes are
 * stored by ReportExportDownloadService and reached through this signed GET
 * route instead of being returned from a Livewire action.
 */
class ReportExportDownloadController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $path = (string) $request->query('path', '');
        $name = (string) $request->query('name', 'report.pdf');

        $allowedPrefix = str_starts_with($path, 'staff-attendance-exports/')
            || str_starts_with($path, 'report-exports/');

        abort_unless(
            $allowedPrefix
                && ! str_contains($path, '..')
                && basename($name) === $name,
            404
        );

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->streamDownload(function () use ($disk, $path): void {
            echo $disk->get($path);
            $disk->delete($path);
        }, $name, ['Content-Type' => ReportExportDownloadService::mimeType($name)]);
    }
}
