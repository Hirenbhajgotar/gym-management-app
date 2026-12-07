<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Widgets;

use App\Contracts\HasFilamentPermissions;
use App\Enums\DefaultRole;
use App\Services\ReportCacheService;
use App\Services\StaffAttendanceService;
use App\Traits\HasTenantAccess;
use App\Traits\ListensToAttendanceStatsUpdates;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

/**
 * The five staff figures are read from the central cache service so every
 * attendance write invalidates them through the existing after-commit observer.
 * Trainers receive only their own figures.
 */
class StaffAttendanceStats extends BaseWidget implements HasFilamentPermissions
{
    use HasTenantAccess;
    use ListensToAttendanceStatsUpdates;

    protected static ?string $pollingInterval = null;

    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => ['widget'],
            DefaultRole::RECEPTIONIST->value => ['widget'],
            DefaultRole::TRAINER->value => ['widget'],
        ];
    }

    protected function getListeners(): array
    {
        return $this->getAttendanceStatsListeners($this->getGymId(), '$refresh');
    }

    protected function getStats(): array
    {
        $gymId = $this->getGymId();

        /** @var \App\Models\User|null $viewer */
        $viewer = auth()->user();
        $viewerId = $viewer !== null && ! $viewer->can('view_any_staff_attendance')
            ? $viewer->id
            : null;

        $overview = fn (): array => resolve(StaffAttendanceService::class)->overview($this->getGym(), $viewerId);

        // Self-scoped figures are viewer-specific; they must never be served
        // from the gym-wide cache entry shared by managers and receptionists.
        /** @var array{days_present: int, worked_hours: float, average_hours_per_session: float, session_count: int, break_count: int, staff_count: int} $figures */
        $figures = $viewerId !== null
            ? $overview()
            : Cache::flexible(
                ReportCacheService::getStaffAttendanceStatsCacheKey($gymId),
                ReportCacheService::getAttendanceStatsCacheTtl(),
                $overview
            );

        return [
            Stat::make('Days present', $figures['days_present']),
            Stat::make('Total worked hours', number_format($figures['worked_hours'], 2) . ' h'),
            Stat::make('Average hours per session', number_format($figures['average_hours_per_session'], 2) . ' h'),
            Stat::make('Session count', $figures['session_count']),
            Stat::make('Break count', $figures['break_count']),
        ];
    }
}
