<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DefaultRole;
use App\Models\User;

class UserPolicy extends BasePolicy
{
    protected static string $tableName = 'user';

    /**
     * Staff biometric enrollment and credential lifecycle are a separate
     * permission from member enrollment: trainers may not enroll colleagues,
     * while managers and receptionists may do so after consent is recorded.
     *
     * The record-aware form is tenant-checked so a permission in gym A cannot
     * enroll a staff member who only belongs to gym B.
     */
    public function manageStaffBiometricCredential(User $user, ?User $subject = null): bool
    {
        if ($user->hasRole(DefaultRole::TRAINER->value)) {
            return false;
        }

        if (! $user->hasAnyRole([
            DefaultRole::SUPER_ADMIN->value,
            DefaultRole::ADMIN->value,
            DefaultRole::GYM_OWNER->value,
            DefaultRole::MANAGER->value,
            DefaultRole::RECEPTIONIST->value,
        ])) {
            return false;
        }

        if ($subject === null) {
            return true;
        }

        $user->loadMissing('gyms');
        $subject->loadMissing('gyms');

        $actorGymIds = $user->gyms->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $subjectGymIds = $subject->gyms->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        if ($subjectGymIds === []) {
            return false;
        }

        return array_intersect($actorGymIds, $subjectGymIds) !== [];
    }
}
