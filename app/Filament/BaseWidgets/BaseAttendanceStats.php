<?php

declare(strict_types=1);

namespace App\Filament\BaseWidgets;

use App\Contracts\HasFilamentPermissions;
use App\Enums\DefaultRole;
use App\Services\AttendanceService;
use App\Services\ReportCacheService;
use App\Traits\HasTenantAccess;
use App\Traits\ListensToAttendanceStatsUpdates;
use Closure;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

abstract class BaseAttendanceStats extends BaseWidget implements HasFilamentPermissions
{
    protected static ?string $pollingInterval = null;

    protected function getListeners(): array
    {
        return $this->getAttendanceStatsListeners($this->getGymId(), '$refresh');
    }

    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => ['widget'],
            DefaultRole::RECEPTIONIST->value => ['widget'],
            DefaultRole::TRAINER->value => ['widget'],
        ];
    }

    use HasTenantAccess;
    use ListensToAttendanceStatsUpdates;

    abstract protected function getAttendanceableType(): string;

    abstract protected function getEntityName(): string;

    abstract protected function getEntityModel(): string;

    /**
     * Optional filter applied to the entities considered absent today.
     *
     * @return (Closure(Builder): Builder)|null
     */
    protected function getAbsentEligibilityFilter(): ?Closure
    {
        return null;
    }

    protected function getStats(): array
    {
        Date::today();
        $attendanceableType = $this->getAttendanceableType();
        $entityName = $this->getEntityName();
        $entityModel = $this->getEntityModel();

        $gymId = (int) $this->getGymId();

        $todayStats = Cache::flexible(
            ReportCacheService::getAttendanceStatsCacheKey($gymId, $attendanceableType),
            ReportCacheService::getAttendanceStatsCacheTtl(),
            fn (): array => AttendanceService::getUserTypeStatsForToday(
                $gymId,
                $attendanceableType,
                $entityModel,
                $this->getAbsentEligibilityFilter()
            )
        );

        $totalPresent = $todayStats['active_count'] ?? 0;

        $totalCompleted = $todayStats['completed_count'] ?? 0;

        $totalAbsent = $todayStats['absent_count'] ?? 0;

        return [
            Stat::make('Active Today', $totalPresent)
                ->description("{$entityName} currently checked in")
                ->descriptionIcon('heroicon-o-user-group')
                ->color('success'),
            Stat::make('Completed Today', $totalCompleted)
                ->description("{$entityName} who checked out today")
                ->descriptionIcon('heroicon-o-check-circle')
                ->color('primary'),
            Stat::make('Absent Today', $totalAbsent)
                ->description("{$entityName} marked absent today")
                ->descriptionIcon('heroicon-o-x-circle')
                ->color('danger'),
        ];
    }
}
