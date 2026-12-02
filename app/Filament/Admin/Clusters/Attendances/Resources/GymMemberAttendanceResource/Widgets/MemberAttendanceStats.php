<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Widgets;

use App\Filament\BaseWidgets\BaseAttendanceStats as BaseWidgetsBaseAttendanceStats;
use App\Models\GymMember;
use Closure;
use Illuminate\Database\Eloquent\Builder;

class MemberAttendanceStats extends BaseWidgetsBaseAttendanceStats
{
    protected function getAttendanceableType(): string
    {
        return GymMember::class;
    }

    protected function getEntityName(): string
    {
        return 'Members';
    }

    protected function getEntityModel(): string
    {
        return GymMember::class;
    }

    /**
     * @return (Closure(Builder): Builder)|null
     */
    protected function getAbsentEligibilityFilter(): ?Closure
    {
        return fn (Builder $query): Builder => $query->eligibleForAttendance();
    }
}
