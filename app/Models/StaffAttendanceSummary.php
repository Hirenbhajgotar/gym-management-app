<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A read-only projection of a staff member on the users table.
 *
 * The staff attendance page aggregates one row per staff identity, using this
 * model so Filament can filter, sort and paginate the figures returned by
 * StaffAttendanceService::scopeSummaryQuery(). It is a separate model rather
 * than a User subclass: it inherits no member credentials, notification or
 * authentication behavior and never writes to the users table. Attendance
 * writes still go through Attendances and its observer.
 */
class StaffAttendanceSummary extends Model
{
    protected $table = 'users';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    /**
     * The pivot keys stay `user_id` even though this is a projection with a
     * different class name; otherwise Filament's tenant scoping would look for
     * a non-existent `staff_attendance_summary_id` pivot column.
     */
    public function gyms(): BelongsToMany
    {
        return $this->belongsToMany(Gym::class, 'gym_user', 'user_id', 'gym_id')
            ->using(GymUser::class)
            ->withPivot(['role', 'active']);
    }
}
