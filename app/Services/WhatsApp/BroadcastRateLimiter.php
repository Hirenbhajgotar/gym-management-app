<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\WhatsAppBroadcast;
use Illuminate\Support\Facades\Cache;

class BroadcastRateLimiter
{
    private const LOCK_TIMEOUT = 10;

    public function __construct(
        private BroadcastLimitResolver $limitResolver
    ) {}

    /**
     * @return array{used: int, remaining: int, limit: int}
     */
    public function getQuota(int $gymId): array
    {
        $dailyLimit = $this->getAllowance($gymId);
        $used = WhatsAppBroadcast::query()->where('gym_id', $gymId)
            ->whereDate('created_at', today())
            ->excludingTerminalStatuses()
            ->count();

        return [
            'used' => $used,
            'remaining' => max(0, $dailyLimit - $used),
            'limit' => $dailyLimit,
        ];
    }

    public function getAllowance(int $gymId): int
    {
        return $this->limitResolver->dailyAllowance($gymId);
    }

    public function getCooldownMinutes(int $gymId): int
    {
        return $this->limitResolver->cooldownMinutes($gymId);
    }

    public function canSend(int $gymId): bool
    {
        $quota = $this->getQuota($gymId);

        if ($quota['remaining'] <= 0) {
            return false;
        }

        if ($this->getCooldown($gymId) !== null) {
            return false;
        }

        return true;
    }

    public function getCooldown(int $gymId): ?int
    {
        $cooldownMinutes = $this->getCooldownMinutes($gymId);

        if ($cooldownMinutes === 0) {
            return null;
        }

        $lastBroadcast = WhatsAppBroadcast::query()->where('gym_id', $gymId)
            ->excludingTerminalStatuses()
            ->latest()
            ->first();

        if (! $lastBroadcast) {
            return null;
        }

        $nextAllowed = $lastBroadcast->created_at?->addMinutes($cooldownMinutes);

        if ($nextAllowed === null || now()->greaterThanOrEqualTo($nextAllowed)) {
            return null;
        }

        return (int) now()->diffInMinutes($nextAllowed, false);
    }

    public function acquireLock(int $gymId): bool
    {
        return Cache::lock("broadcast-rate-{$gymId}", self::LOCK_TIMEOUT)->get();
    }
}
