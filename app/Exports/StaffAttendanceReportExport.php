<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Gym;
use App\Services\StaffAttendanceService;
use Carbon\Carbon;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * CSV view of the figures shown on the staff attendance page.
 *
 * Rows come from the same type-scoped aggregation as the page, so a staff
 * user id can never be paired with a member or trainer attendance row. The
 * caller supplies the currently visible filters and any self-scope for the
 * signed-in viewer.
 */
class StaffAttendanceReportExport implements FromCollection, Responsable, ShouldAutoSize, WithHeadings, WithMapping
{
    use Exportable;

    private string $fileName = 'staff-attendance-report.csv';

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        private Gym $gym,
        private array $filters = [],
        private ?int $viewerUserId = null
    ) {}

    public function collection(): Collection
    {
        return resolve(StaffAttendanceService::class)->summaries(
            $this->gym,
            staffUserId: $this->intFilter('staff_user_id'),
            role: $this->stringFilter('role'),
            from: $this->dateFilter('from'),
            to: $this->dateFilter('to'),
            viewerUserId: $this->viewerUserId,
        );
    }

    public function headings(): array
    {
        return [
            'Staff Member',
            'Email',
            'Role',
            'Days Present',
            'Absent Days',
            'Worked Hours',
            'Average Hours Per Session',
            'Sessions',
            'Breaks',
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function map($row): array
    {
        return [
            $row['name'],
            $row['email'],
            $row['role'] ?? '',
            $row['days_present'],
            $row['absent_days'] ?? 0,
            number_format((float) $row['worked_hours'], 2),
            number_format((float) $row['average_hours_per_session'], 2),
            $row['session_count'],
            $row['break_count'],
        ];
    }

    private function intFilter(string $key): ?int
    {
        $value = $this->filters[$key] ?? null;

        return blank($value) ? null : (int) $value;
    }

    private function stringFilter(string $key): ?string
    {
        $value = $this->filters[$key] ?? null;

        return blank($value) ? null : (string) $value;
    }

    private function dateFilter(string $key): ?Carbon
    {
        $value = $this->filters[$key] ?? null;

        return blank($value) ? null : Carbon::parse((string) $value);
    }
}
