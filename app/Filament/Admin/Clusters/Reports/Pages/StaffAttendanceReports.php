<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Reports\Pages;

use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource;
use App\Filament\Admin\Clusters\Reports;
use App\Filament\BasePages\BasePage;
use App\Interfaces\ShareableReport;
use App\Services\StaffAttendanceExportService;
use App\Services\StaffAttendanceService;
use App\Traits\HasReportFilters;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;

class StaffAttendanceReports extends BasePage implements HasForms, ShareableReport
{
    use HasReportFilters;
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationLabel = 'Staff Attendance Reports';

    protected static ?string $title = 'Staff Attendance Analytics';

    protected static ?int $navigationSort = 6;

    protected static ?string $cluster = Reports::class;

    protected static string $view = 'filament.clusters.reports.pages.staff-attendance-reports';

    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::GYM_OWNER->value => ['page'],
            DefaultRole::MANAGER->value => ['page'],
            DefaultRole::RECEPTIONIST->value => ['page'],
            DefaultRole::TRAINER->value => [],
        ];
    }

    protected function getListeners(): array
    {
        return [
            "echo-private:reports.{$this->getGymId()},.AttendanceStatsUpdated" => '$refresh',
        ];
    }

    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = [
                'from' => now()->startOfMonth()->toDateString(),
                'to' => now()->toDateString(),
                'role' => DefaultRole::TRAINER->value,
                'staff_user_id' => null,
            ];
        }
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Section::make('')
                ->schema([
                    DatePicker::make('from')->label('From Date')->native(false),
                    DatePicker::make('to')->label('To Date')->native(false),
                    Select::make('role')
                        ->label('Role')
                        ->options(collect(DefaultRole::staffRoles())->mapWithKeys(
                            fn (DefaultRole $role): array => [$role->value => $role->getLabel()]
                        )->all())
                        ->placeholder('All staff roles'),
                ])->columns(3),
        ])->statePath('filters');
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float|int>}
     */
    public function getSummaryStats(): array
    {
        $gymId = $this->getGymId();
        $gym = Filament::getTenant();

        if ($gym === null) {
            return ['rows' => [], 'totals' => []];
        }

        $filters = $this->filters ?? [];
        $rows = resolve(StaffAttendanceService::class)->summaries(
            $gym,
            isset($filters['staff_user_id']) ? (int) $filters['staff_user_id'] : null,
            $filters['role'] ?? null,
            filled($filters['from'] ?? null) ? Carbon::parse((string) $filters['from']) : null,
            filled($filters['to'] ?? null) ? Carbon::parse((string) $filters['to']) : null,
            StaffAttendanceResource::selfScopedViewerId()
        )->all();

        return [
            'rows' => $rows,
            'totals' => [
                'staff' => count($rows),
                'days_present' => array_sum(array_column($rows, 'days_present')),
                'absent_days' => array_sum(array_column($rows, 'absent_days')),
                'worked_hours' => round((float) array_sum(array_column($rows, 'worked_hours')), 2),
            ],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Refresh')
                ->icon('phosphor-arrows-clockwise')
                ->color('gray')
                ->action(fn () => $this->dispatch('$refresh')),

            Action::make('export_staff_report_csv')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $gym = Filament::getTenant();
                    abort_unless($gym !== null, 404);

                    $filters = $this->filters ?? [];

                    resolve(StaffAttendanceExportService::class)->sendCsv(
                        $gym,
                        [
                            'staff_user_id' => $filters['staff_user_id'] ?? null,
                            'role' => $filters['role'] ?? null,
                            'from' => $filters['from'] ?? null,
                            'to' => $filters['to'] ?? null,
                        ],
                        StaffAttendanceResource::selfScopedViewerId()
                    );
                }),

            Action::make('export_staff_report_pdf')
                ->label('Export PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(function () {
                    $gym = Filament::getTenant();
                    abort_unless($gym !== null, 404);

                    resolve(StaffAttendanceExportService::class)->sendPdf(
                        $gym,
                        $this->getSummaryStats()['rows'],
                        $this->filters ?? [],
                    );
                }),
            ...$this->getFilterActions(),
        ];
    }

    public function getSharedReportData(): array
    {
        return ['stats' => $this->getSummaryStats()];
    }

    public function getSharedReportTitle(): string
    {
        return 'Staff Attendance Report';
    }
}
