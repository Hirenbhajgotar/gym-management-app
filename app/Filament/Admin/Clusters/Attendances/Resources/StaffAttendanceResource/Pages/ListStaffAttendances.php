<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages;

use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource;
use App\Models\Gym;
use App\Traits\ListensToAttendanceStatsUpdates;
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
            || $user->hasAnyRole(['super_admin', 'admin', 'gym_owner']);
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
                ->modifyQueryUsing(fn (Builder $query) => $query->whereBetween(
                    'attendances.created_at',
                    [Date::today(), Date::today()->copy()->endOfDay()]
                ))
                ->badge($counts['today']),

            'week' => Tab::make('This Week')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereBetween(
                    'attendances.created_at',
                    [Date::now()->startOfWeek(), Date::now()->endOfWeek()]
                ))
                ->badge($counts['week']),

            'month' => Tab::make('This Month')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereBetween(
                    'attendances.created_at',
                    [Date::now()->startOfMonth(), Date::now()->endOfMonth()]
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
