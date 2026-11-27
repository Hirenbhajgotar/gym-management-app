<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Pages;

use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource;
use App\Models\Gym;
use App\Traits\ListensToAttendanceStatsUpdates;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

class ListGymMemberAttendances extends ListRecords
{
    use ListensToAttendanceStatsUpdates;

    protected static string $resource = GymMemberAttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->icon('heroicon-o-plus-circle')
                ->color('primary'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return GymMemberAttendanceResource::getWidgets();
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
    }

    public function getTabs(): array
    {
        $resource = static::getResource();

        return [
            'today' => Tab::make('Today')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereDate('created_at', Date::today()))
                ->badge($resource::getEloquentQuery()->whereDate('created_at', Date::today())->count()),

            'week' => Tab::make('This Week')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereBetween('created_at', [Date::now()->startOfWeek(), Date::now()->endOfWeek()]))
                ->badge($resource::getEloquentQuery()->whereBetween('created_at', [Date::now()->startOfWeek(), Date::now()->endOfWeek()])->count()),

            'month' => Tab::make('This Month')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereBetween('created_at', [Date::now()->startOfMonth(), Date::now()->endOfMonth()]))
                ->badge($resource::getEloquentQuery()->whereBetween('created_at', [Date::now()->startOfMonth(), Date::now()->endOfMonth()])->count()),

            'all' => Tab::make('All')
                ->badge($resource::getEloquentQuery()->count()),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'today';
    }
}
