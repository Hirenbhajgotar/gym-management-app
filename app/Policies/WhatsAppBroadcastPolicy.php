<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WhatsAppBroadcast;

/**
 * Gates the read-only broadcast-level Message Activity resource.
 *
 * The permission slug is deliberately `message_activity` so the resource and
 * the recipient drill-down share one set of view abilities. The gym check is
 * defence in depth on top of the resource's tenant-scoped query.
 */
class WhatsAppBroadcastPolicy extends BasePolicy
{
    protected static string $tableName = 'message_activity';

    public function viewAny(User $user): bool
    {
        return $user->can(static::getPermissionName('view_any'));
    }

    public function view(User $user, mixed $model): bool
    {
        if (! $model instanceof WhatsAppBroadcast) {
            return false;
        }

        return $user->can(static::getPermissionName('view'))
            && $this->userCanActOnGym($user, $model->gym_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, mixed $model): bool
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
