<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\DefaultRole;
use App\Enums\UserStatus;
use App\Models\Gym;
use App\Models\User;
use App\Notifications\WhatsAppAccountStateChangedNotification;
use App\Services\WhatsApp\WhatsAppStateChangeDiff;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The single notifier reached from both the WhatsApp account and phone number
 * observers. It fans the same set of material state changes out to the gym
 * owner (mail and database) and to active owners, managers and receptionists
 * (database). No per-type notification setting gates these notices.
 */
class NotifyWhatsAppAccountStateChanges implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{label: string, previous: string, current: string}>  $changes
     */
    public function __construct(
        public int $gymId,
        public array $changes,
    ) {}

    /**
     * Queue the shared notifier only after the surrounding transaction commits,
     * so a rolled-back save never notifies.
     *
     * @param  list<array{label: string, previous: string, current: string}>  $changes
     */
    public static function dispatchAfterCommit(int $gymId, array $changes): void
    {
        DB::afterCommit(static function () use ($gymId, $changes): void {
            self::dispatch($gymId, $changes);
        });
    }

    public function handle(): void
    {
        if ($this->changes === []) {
            return;
        }

        $gym = Gym::query()->find($this->gymId);

        if (! $gym instanceof Gym) {
            return;
        }

        $acquiredKeys = [];
        $changes = $this->filterRateLimitedChanges($acquiredKeys);

        if ($changes === []) {
            return;
        }

        try {
            $owner = $gym->owner();

            if ($owner instanceof User) {
                $owner->notify(new WhatsAppAccountStateChangedNotification($gym, $changes, true));
            }

            $staff = User::query()
                ->whereHas('gyms', function ($query): void {
                    $query->where('gyms.id', $this->gymId)
                        ->where('gym_user.active', true)
                        ->whereIn('gym_user.role', [
                            DefaultRole::GYM_OWNER->value,
                            DefaultRole::MANAGER->value,
                            DefaultRole::RECEPTIONIST->value,
                        ]);
                })
                ->where('status', UserStatus::ACTIVE)
                ->get();

            foreach ($staff as $user) {
                if ($owner instanceof User && $user->is($owner)) {
                    continue;
                }

                $user->notify(new WhatsAppAccountStateChangedNotification($gym, $changes, false));
            }
        } catch (Throwable $e) {
            foreach ($acquiredKeys as $key) {
                Cache::forget($key);
            }

            throw $e;
        }
    }

    /**
     * Suppress duplicate WABA verification alerts for the same gym and target
     * status within 6 hours while letting non-verification changes pass through.
     *
     * @param  list<string>  $acquiredKeys
     * @return list<array{label: string, previous: string, current: string}>
     */
    private function filterRateLimitedChanges(array &$acquiredKeys): array
    {
        $filtered = [];

        foreach ($this->changes as $change) {
            if ($change['label'] === WhatsAppStateChangeDiff::VERIFICATION_LABEL) {
                $slug = Str::slug($change['current'], '_');
                $cacheKey = "whatsapp:state_notify:{$this->gymId}:verification:{$slug}";

                if (! Cache::add($cacheKey, true, now()->addHours(6))) {
                    continue;
                }

                $acquiredKeys[] = $cacheKey;
            }

            $filtered[] = $change;
        }

        return $filtered;
    }
}
