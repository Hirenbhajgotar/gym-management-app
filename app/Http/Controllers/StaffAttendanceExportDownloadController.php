<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a stored staff attendance export outside the Livewire update request.
 *
 * Returning binary file bytes from a Livewire action makes Livewire JSON-encode
 * them and fails with "Malformed UTF-8 characters". The action stores the file
 * and sends a signed link to this plain GET route instead.
 */
class StaffAttendanceExportDownloadController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $path = (string) $request->query('path', '');
        $name = (string) $request->query('name', 'staff-attendance-report.pdf');

        abort_unless(
            str_starts_with($path, 'staff-attendance-exports/')
                && ! str_contains($path, '..')
                && basename($name) === $name,
            404
        );

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $contentType = str_ends_with($name, '.csv')
            ? 'text/csv; charset=UTF-8'
            : 'application/pdf';

        return response()->streamDownload(function () use ($disk, $path): void {
            echo $disk->get($path);
            $disk->delete($path);
        }, $name, ['Content-Type' => $contentType]);
    }
}
