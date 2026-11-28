<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DefaultRole;
use App\Enums\UserStatus;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staged trainer-to-user identity folding (ADR-0021).
 *
 * The trainer roster stays as a compatibility alias: historical attendance
 * keeps its Trainer subject and is read through the user link rather than
 * being rewritten.
 */
class TrainerIdentityService
{
    public function __construct(private readonly RolesAndPermissionsService $rolesAndPermissions) {}

    /**
     * Link every unlinked trainer to a user identity, matching by gym and
     * email first and giving unmatched trainers a trainer-role user account.
     *
     * @return array{linked_existing: int, reused_existing: int, users_created: int, roles_assigned: int, skipped_no_email: int, already_linked: int}
     */
    public function backfill(?int $gymId = null, bool $dryRun = false): array
    {
        $stats = [
            'linked_existing' => 0,
            'reused_existing' => 0,
            'users_created' => 0,
            'roles_assigned' => 0,
            'skipped_no_email' => 0,
            'already_linked' => 0,
        ];

        $trainers = Trainer::query()->with('gym')
            ->when($gymId !== null, fn ($query) => $query->where('gym_id', $gymId))
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($trainers, $dryRun, &$stats): void {
            foreach ($trainers as $trainer) {
                $this->backfillTrainer($trainer, $dryRun, $stats);
            }
        });

        return $stats;
    }

    /**
     * Compatibility map of trainer roster row to user identity.
     *
     * @return Collection<int, int> trainer id => user id
     */
    public function compatibilityMapping(?int $gymId = null): Collection
    {
        return Trainer::query()
            ->whereNotNull('user_id')
            ->when($gymId !== null, fn ($query) => $query->where('gym_id', $gymId))
            ->orderBy('id')
            ->pluck('user_id', 'id');
    }

    /**
     * Historical trainer attendance for a user, resolved through the
     * compatibility mapping. Rows keep their Trainer subject type.
     *
     * @return Collection<int, Attendances>
     */
    public function historicalAttendancesFor(User $user, ?int $gymId = null): Collection
    {
        $trainerIds = Trainer::query()->where('user_id', $user->id)
            ->when($gymId !== null, fn ($query) => $query->where('gym_id', $gymId))
            ->pluck('id');

        if ($trainerIds->isEmpty()) {
            return new Collection();
        }

        return Attendances::query()
            ->where('attendanceable_type', Trainer::class)
            ->whereIn('attendanceable_id', $trainerIds)
            ->when($gymId !== null, fn ($query) => $query->where('gym_id', $gymId))
            ->orderBy('check_in_time')
            ->get();
    }

    /**
     * @param  array{linked_existing: int, reused_existing: int, users_created: int, roles_assigned: int, skipped_no_email: int, already_linked: int}  $stats
     */
    private function backfillTrainer(Trainer $trainer, bool $dryRun, array &$stats): void
    {
        if ($trainer->user_id !== null) {
            $stats['already_linked']++;

            return;
        }

        $email = $trainer->email === null ? null : trim($trainer->email);

        if ($email === null || $email === '') {
            $stats['skipped_no_email']++;

            return;
        }

        /** @var Gym $gym */
        $gym = $trainer->gym;

        // Emails are unique across users, so this cannot select two identities.
        $user = User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();

        if ($user !== null && $this->hasTrainerRoleAtGym($user, $gym)) {
            $stats['linked_existing']++;

            if (! $dryRun) {
                $trainer->update(['user_id' => $user->id]);
            }

            return;
        }

        if ($user === null) {
            $stats['users_created']++;

            if ($dryRun) {
                return;
            }

            $user = User::query()->create([
                'name' => $trainer->name ?: $email,
                'email' => $email,
                'password' => Hash::make(Str::random(32)),
                'status' => UserStatus::ACTIVE,
            ]);
        } else {
            $stats['reused_existing']++;
        }

        $stats['roles_assigned']++;

        if ($dryRun) {
            return;
        }

        $this->ensureTrainerRoleExists($gym);
        $this->rolesAndPermissions->assignRoleToTenant($gym, $user, DefaultRole::TRAINER);

        $user->gyms()->syncWithoutDetaching([
            $gym->id => ['role' => DefaultRole::TRAINER->value, 'active' => true],
        ]);

        $trainer->update(['user_id' => $user->id]);
    }

    private function hasTrainerRoleAtGym(User $user, Gym $gym): bool
    {
        // Only a trainer role attached to this gym counts; a trainer role at a
        // different tenant must never match by email alone.
        $hasTenantRole = DB::table('model_has_roles as mhr')
            ->join('roles', 'roles.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', User::class)
            ->where('mhr.model_id', $user->id)
            ->where('mhr.gym_id', $gym->id)
            ->where('roles.gym_id', $gym->id)
            ->where('roles.name', DefaultRole::TRAINER->value)
            ->exists();

        if ($hasTenantRole) {
            return true;
        }

        return $user->gyms()
            ->where('gyms.id', $gym->id)
            ->wherePivot('role', DefaultRole::TRAINER->value)
            ->wherePivot('active', true)
            ->exists();
    }

    private function ensureTrainerRoleExists(Gym $gym): void
    {
        Role::query()->firstOrCreate([
            'name' => DefaultRole::TRAINER->value,
            'guard_name' => config('filament-permissions.guard_name', 'web'),
            'gym_id' => $gym->id,
        ]);

        resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
