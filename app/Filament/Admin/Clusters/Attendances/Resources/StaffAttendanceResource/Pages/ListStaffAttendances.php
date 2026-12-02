<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages;

use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource;
use App\Models\Gym;
use App\Services\StaffAttendanceExportService;
use App\Services\StaffAttendanceService;
use App\Traits\ListensToAttendanceStatsUpdates;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

class ListStaffAttendances extends ListRecords
{
    use ListensToAttendanceStatsUpdates;

    protected static string $resource = StaffAttendanceResource::class;

    /**
     * A trainer may not view any staff attendance in general, but must be able
     * to open this page to see their own row (scoped in the resource query).
     */
    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->can('view_staff_attendance')
            || $user->can('view_any_staff_attendance')
            || $user->hasAnyRole(DefaultRole::elevatedRoleValues());
    }

    /**
     * The date filters are applied before the summary subqueries are built, so
     * days-present follows the same window as hours, sessions and breaks.
     */
    protected function getTableQuery(): ?Builder
    {
        $filters = $this->tableFilters ?? [];

        return StaffAttendanceResource::getEloquentQuery(
            $this->filterDate($filters['date_from'] ?? null),
            $this->filterDate($filters['date_to'] ?? null),
        );
    }

    private function canExport(): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasAnyRole(DefaultRole::elevatedRoleValues())
                || $user->can('export_staff_attendance'));
    }

    private function filterDate(mixed $filter): ?Carbon
    {
        $value = $this->filterValue($filter, 'date');

        return blank($value) ? null : Carbon::parse((string) $value);
    }

    /**
     * The export uses the page's active filters and the same self-scope as the
     * table, so a trainer can only download their own figures.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_staff_attendance_csv')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => $this->canExport())
                ->action(function () {
                    $gym = Filament::getTenant();
                    abort_unless($gym !== null, 404);

                    resolve(StaffAttendanceExportService::class)->sendCsv(
                        $gym,
                        $this->csvFilters(),
                        StaffAttendanceResource::selfScopedViewerId()
                    );
                }),

            Action::make('export_staff_attendance_pdf')
                ->label('Export PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn (): bool => $this->canExport())
                ->action(function () {
                    $gym = Filament::getTenant();
                    abort_unless($gym !== null, 404);

                    $filters = $this->csvFilters();
                    $rows = resolve(StaffAttendanceService::class)->summaries(
                        $gym,
                        $filters['staff_user_id'] !== null ? (int) $filters['staff_user_id'] : null,
                        $filters['role'],
                        $filters['from'] !== null ? Carbon::parse((string) $filters['from']) : null,
                        $filters['to'] !== null ? Carbon::parse((string) $filters['to']) : null,
                        StaffAttendanceResource::selfScopedViewerId()
                    );

                    resolve(StaffAttendanceExportService::class)->sendPdf($gym, $rows->all(), $filters);
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function csvFilters(): array
    {
        $filters = $this->tableFilters ?? [];

        return [
            'staff_user_id' => $this->filterValue($filters['staff_member'] ?? null),
            'role' => $this->filterValue($filters['role'] ?? null),
            'from' => $this->filterValue($filters['date_from'] ?? null, 'date'),
            'to' => $this->filterValue($filters['date_to'] ?? null, 'date'),
        ];
    }

    private function filterValue(mixed $filter, string $key = 'value'): mixed
    {
        if (is_array($filter)) {
            return $filter[$key] ?? null;
        }

        return $filter;
    }

    protected function getHeaderWidgets(): array
    {
        return StaffAttendanceResource::getWidgets();
    }

    public function getListeners(): array
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();

        return $this->getAttendanceStatsListeners($tenant?->id, 'resetAttendanceTable');
    }

    public function resetAttendanceTable(): void
    {
        $this->flushCachedTableRecords();
        unset($this->cachedTabs);
    }

    public function getTabs(): array
    {
        $counts = StaffAttendanceResource::getCachedTabCounts();

        return [
            'today' => Tab::make('Today')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereRaw(
                    StaffAttendanceService::sessionDateSql('attendances') . ' = ?',
                    [Date::today()->toDateString()]
                ))
                ->badge($counts['today']),

            'week' => Tab::make('This Week')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereRaw(
                    StaffAttendanceService::sessionDateSql('attendances') . ' BETWEEN ? AND ?',
                    [Date::now()->startOfWeek()->toDateString(), Date::now()->endOfWeek()->toDateString()]
                ))
                ->badge($counts['week']),

            'month' => Tab::make('This Month')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereRaw(
                    StaffAttendanceService::sessionDateSql('attendances') . ' BETWEEN ? AND ?',
                    [Date::now()->startOfMonth()->toDateString(), Date::now()->endOfMonth()->toDateString()]
                ))
                ->badge($counts['month']),

            'all' => Tab::make('All')
                ->badge($counts['all']),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'today';
    }
}
