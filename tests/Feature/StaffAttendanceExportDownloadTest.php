<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffAttendanceExportDownloadTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function a_signed_link_streams_a_stored_pdf_outside_livewire(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('staff-attendance-exports/report.pdf', '%PDF-1.4 test content');

        $url = URL::temporarySignedRoute(
            'staff-attendance.exports.download',
            now()->addMinutes(10),
            ['path' => 'staff-attendance-exports/report.pdf', 'name' => 'staff-attendance-report.pdf'],
        );

        $response = $this->get($url);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', (string) $response->streamedContent());
    }
}
