<?php

declare(strict_types=1);

namespace App\Support\Biometrics;

use App\Enums\DefaultRole;
use App\Models\BiometricDevice;
use App\Models\Trainer;
use App\Models\User;

/**
 * Shared policy for staff terminal credentials (ADR-0020 and ADR-0021).
 *
 * The staff PIN is prefixed so a staff credential can never collide with a
 * member PIN, which is the member's numeric id. Terminal admin privilege is a
 * per-device setting with a default of 14; member and existing trainer
 * credentials keep normal-user privilege 0 because their commands do not carry
 * a Privilege payload at all.
 */
final class StaffCredentialPolicy
{
    public const PIN_PREFIX = 'STAFF-';

    public const DEFAULT_ADMIN_PRIVILEGE = 14;

    public const CONFIG_KEY = 'adms_admin_privilege';

    public static function pin(User $staff): string
    {
        return self::PIN_PREFIX . $staff->getKey();
    }

    /**
     * Resolve the terminal admin privilege snapshotted for this device.
     *
     * An absent, non-numeric or out-of-range override degrades to the default
     * rather than granting an arbitrary terminal role.
     */
    public static function adminPrivilege(BiometricDevice $device): int
    {
        $config = $device->provider_config;
        $raw = is_array($config) ? ($config[self::CONFIG_KEY] ?? null) : null;

        if (! is_numeric($raw)) {
            return self::DEFAULT_ADMIN_PRIVILEGE;
        }

        $privilege = (int) $raw;

        return $privilege >= 0 && $privilege <= 255 ? $privilege : self::DEFAULT_ADMIN_PRIVILEGE;
    }

    /**
     * Whether this user is a staff member at the given gym.
     *
     * Managers and receptionists carry the gym-scoped role on the `gym_user`
     * pivot. Trainers are resolved through their staged roster link (ADR-0021)
     * as well, because older rosters may predate the pivot row.
     */
    public static function isStaffAt(User $staff, int $gymId): bool
    {
        // Owners and administrators are never staff, even when their gym_user
        // pivot happens to carry a staff role. This matches the attendance read
        // side (StaffAttendanceService::staffUsers()).
        if ($staff->hasAnyRole(DefaultRole::elevatedRoleValues())) {
            return false;
        }

        if ($staff->gyms()->where('gym_id', $gymId)
            ->where('active', true)
            ->whereIn('gym_user.role', DefaultRole::staffRoleValues())->exists()) {
            return true;
        }

        return Trainer::query()
            ->where('gym_id', $gymId)
            ->where('user_id', $staff->getKey())
            ->exists();
    }
}
