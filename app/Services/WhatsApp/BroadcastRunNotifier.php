<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\BroadcastRunSkipReasonEnum;
use App\Enums\DefaultRole;
use App\Models\Permission;
use App\Models\User;
use App\Models\WhatsAppBroadcast;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Delivers in-app notifications for broadcast-run outcomes.
 *
 * Recipients are the gym's administrators who can view broadcast series (or
 * the broadcast page) and the series creator, even when that creator is not an
 * administrator. Staff without either permission are never notified, and each
 * recipient receives one notification per outcome.
 */
final class BroadcastRunNotifier
{
    public function notifySkipped(WhatsAppBroadcast $run, BroadcastRunSkipReasonEnum $reason): void
    {
        $this->send(
            $run,
            'Broadcast run skipped',
            "A broadcast run was skipped: {$reason->value}. No messages were sent and your daily allowance was not consumed.",
        );
    }

    public function notifyRejected(WhatsAppBroadcast $run, string $reason): void
    {
        $this->send(
            $run,
            'Broadcast run rejected',
            "A broadcast run was rejected by the provider: {$reason}. Review the run before sending again.",
        );
    }

    private function send(WhatsAppBroadcast $run, string $title, string $body): void
    {
        foreach ($this->recipients($run) as $user) {
            Notification::make()
                ->title($title)
                ->body($body)
                ->danger()
                ->sendToDatabase($user);
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(WhatsAppBroadcast $run): Collection
    {
        /** @var array<int, int> $permissionIds */
        $permissionIds = Permission::query()
            ->whereIn('name', ['view_any_broadcast_series', 'view_broadcast_series', 'page_broadcast'])
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        /** @var Collection<int, User> $recipients */
        $recipients = User::query()
            ->whereHas('gyms', static function (Builder $query) use ($run): void {
                $query->where('gyms.id', $run->gym_id);
            })
            ->whereHas('roles', static function (Builder $query) use ($run, $permissionIds): void {
                $query->whereIn('roles.name', DefaultRole::elevatedRoleValues())
                    ->where(static function (Builder $roles) use ($run): void {
                        $roles->whereNull('roles.gym_id')
                            ->orWhere('roles.gym_id', $run->gym_id);
                    })
                    ->whereHas('permissions', static function (Builder $permissions) use ($permissionIds): void {
                        $permissions->whereIn('permissions.id', $permissionIds);
                    });
            })
            ->get();

        $creatorId = $run->series?->created_by_user_id;

        if ($creatorId !== null) {
            /** @var User|null $creator */
            $creator = User::query()->find($creatorId);

            if ($creator !== null) {
                $recipients->push($creator);
            }
        }

        return $recipients->unique('id')->values();
    }
}
