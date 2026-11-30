<?php

declare(strict_types=1);

namespace App\Services;

use App\Exports\StaffAttendanceReportExport;
use App\Models\Gym;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;

/**
 * Generates staff attendance exports as stored files and sends a signed
 * download link. Binary bytes must never be returned from a Livewire action:
 * Livewire JSON-encodes the response and fails on the PDF/CSV byte stream.
 */
class StaffAttendanceExportService
{
    public function sendPdf(Gym $gym, array $rows, array $filters, string $filename = 'staff-attendance-report.pdf'): void
    {
        $path = $this->store(
            extension: 'pdf',
            content: Pdf::loadView('pdf.staff-attendance-report', [
                'rows' => $rows,
                'gym' => $gym,
                'filters' => $filters,
            ])->output(),
        );

        $this->notify($path, $filename, 'Staff attendance PDF is ready.');
    }

    public function sendCsv(
        Gym $gym,
        array $filters,
        ?int $viewerUserId = null,
        string $filename = 'staff-attendance-report.csv'
    ): void {
        $path = $this->store(
            extension: 'csv',
            content: ExcelFacade::raw(
                new StaffAttendanceReportExport($gym, $filters, $viewerUserId),
                Excel::CSV,
            ),
        );

        $this->notify($path, $filename, 'Staff attendance CSV is ready.');
    }

    private function store(string $extension, string $content): string
    {
        $path = 'staff-attendance-exports/' . Str::uuid()->toString() . '.' . $extension;
        Storage::disk('local')->put($path, $content);

        return $path;
    }

    private function notify(string $path, string $filename, string $body): void
    {
        $url = URL::temporarySignedRoute(
            'staff-attendance.exports.download',
            now()->addMinutes(30),
            ['path' => $path, 'name' => $filename],
        );

        Notification::make()
            ->title('Export ready')
            ->body($body)
            ->success()
            ->actions([
                NotificationAction::make('download')
                    ->label('Download')
                    ->url($url, shouldOpenInNewTab: true)
                    ->markAsRead(),
            ])
            ->send();
    }
}
