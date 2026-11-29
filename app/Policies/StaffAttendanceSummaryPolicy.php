<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DefaultRole;
use App\Models\User;

/**
 * Staff attendance is a separate surface from member and trainer attendance.
 * Trainers may view it only for themselves; managers, receptionists, owners and
 * administrators hold the broader permissions assigned to their roles.
 */
class StaffAttendanceSummaryPolicy extends BasePolicy
{
    protected static string $tableName = 'staff_attendance';

    /**
     * Owners, administrators and super administrators have full access without
     * needing per-action permissions assigned to their roles.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasAnyRole([
            DefaultRole::SUPER_ADMIN->value,
            DefaultRole::ADMIN->value,
            DefaultRole::GYM_OWNER->value,
        ])) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can(static::getPermissionName('view_any'))
            || $user->hasAnyRole([
                DefaultRole::SUPER_ADMIN->value,
                DefaultRole::ADMIN->value,
                DefaultRole::GYM_OWNER->value,
            ]);
    }
}
