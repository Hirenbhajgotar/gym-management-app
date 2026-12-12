<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BroadcastSeries;
use App\Models\User;

/**
 * Gates the tenant-scoped broadcast-series resource.
 *
 * The permission slug is the table name, so the generated abilities are
 * view_any_broadcast_series, view_broadcast_series, update_broadcast_series,
 * and so on. The gym check is defence in depth on top of the resource query
 * scope: a permission for one tenant must never authorize a series of another.
 */
class BroadcastSeriesPolicy extends BasePolicy
{
    protected static string $tableName = 'broadcast_series';

    public function viewAny(User $user): bool
    {
        return $user->can(static::getPermissionName('view_any'));
    }

    public function view(User $user, mixed $model): bool
    {
        if (! $model instanceof BroadcastSeries) {
            return false;
        }

        return $user->can(static::getPermissionName('view'))
            && $this->userCanActOnGym($user, $model->gym_id);
    }

    public function update(User $user, mixed $model): bool
    {
        if (! $model instanceof BroadcastSeries) {
            return false;
        }

        return $user->can(static::getPermissionName('update'))
            && $this->userCanActOnGym($user, $model->gym_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, mixed $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
