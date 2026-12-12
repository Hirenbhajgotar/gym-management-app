<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppUsageLog;
use Illuminate\Support\Facades\Cache;

class BroadcastRateLimiter
{
    private const LOCK_TIMEOUT = 10;

    public function __construct(
        private BroadcastLimitResolver $limitResolver
    ) {}

    /**
     * Meta's authoritative tier is a rolling unique-recipient budget, so a
     * synced WABA tenant's allowance is consumed by distinct recipients logged
     * in the last 24 hours. Every other tenant keeps the documented local
     * broadcast-count fallback. Skipped runs are non-counting in both bases.
     *
     * @return array{used: int, remaining: int, limit: int, basis: string}
     */
    public function getQuota(int $gymId): array
    {
        $dailyLimit = $this->getAllowance($gymId);
        $usesRecipientBudget = $this->limitResolver->usesRecipientBudget($gymId);
        $used = $usesRecipientBudget
            ? $this->recipientBudgetUsed($gymId)
            : WhatsAppBroadcast::query()->where('gym_id', $gymId)
                ->whereDate('created_at', today())
                ->excludingTerminalStatuses()
                ->count();

        return [
            'used' => $used,
            'remaining' => max(0, $dailyLimit - $used),
            'limit' => $dailyLimit,
            'basis' => $usesRecipientBudget ? 'recipients' : 'broadcasts',
        ];
    }

    /**
     * Distinct recipients actually sent to in the rolling 24-hour window.
     * Failed usage-log rows do not consume the provider allowance.
     */
    public function recipientBudgetUsed(int $gymId): int
    {
        return (int) WhatsAppUsageLog::query()
            ->where('gym_id', $gymId)
            ->whereIn('status', [
                WhatsAppUsageLogStatusEnum::SENT->value,
                WhatsAppUsageLogStatusEnum::DELIVERED->value,
            ])
            ->where('sent_at', '>=', now()->subDay())
            ->distinct()
            ->count('recipient');
    }

    public function getAllowance(int $gymId): int
    {
        return $this->limitResolver->dailyAllowance($gymId);
    }

    public function getCooldownMinutes(int $gymId): int
    {
        return $this->limitResolver->cooldownMinutes($gymId);
    }

    /**
     * Whether the tenant may start a send now.
     *
     * A recipient-budget tenant (Meta synced WABA) must still have enough of
     * the rolling 24-hour budget to cover every recipient in this run. A
     * broadcast-count tenant keeps the original "any remaining slot" rule.
     */
    public function canSend(int $gymId, ?int $targetCount = null): bool
    {
        $quota = $this->getQuota($gymId);

        if ($quota['remaining'] <= 0) {
            return false;
        }

        if ($quota['basis'] === 'recipients'
            && $targetCount !== null
            && $quota['remaining'] < $targetCount) {
            return false;
        }

        if ($this->getCooldown($gymId) !== null) {
            return false;
        }

        return true;
    }

    /**
     * The remaining cooldown in whole minutes, or null when no cooldown applies.
     *
     * Only rows that represent an actual send attempt start the cooldown.
     * Scheduled rows are future work and skipped or cancelled rows never sent,
     * so none of them may block a Send Now or a closer clock slot.
     */
    public function getCooldown(int $gymId): ?int
    {
        $cooldownMinutes = $this->getCooldownMinutes($gymId);

        if ($cooldownMinutes === 0) {
            return null;
        }

        $lastBroadcast = WhatsAppBroadcast::query()->where('gym_id', $gymId)
            ->whereIn('status', [
                WhatsAppBroadcastStatusEnum::SENDING->value,
                WhatsAppBroadcastStatusEnum::COMPLETED->value,
                WhatsAppBroadcastStatusEnum::COMPLETED_WITH_ERRORS->value,
                WhatsAppBroadcastStatusEnum::FAILED->value,
            ])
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
