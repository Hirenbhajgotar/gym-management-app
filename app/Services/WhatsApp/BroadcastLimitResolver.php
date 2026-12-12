<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\WhatsAppAccount;

/**
 * Resolves the effective broadcast allowance and cooldown for one gym.
 *
 * Resolution order for both values: tenant override, provider configuration,
 * then the legacy global value. The source column records who owns the daily
 * limit so a provider sync can write an authoritative value without a later
 * manual edit silently replacing it. Cooldown is always a local policy and is
 * never overwritten by a provider sync.
 */
final class BroadcastLimitResolver
{
    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_META = 'meta';

    public function dailyAllowance(int $gymId): int
    {
        $account = $this->account($gymId);

        if ($account?->broadcast_daily_limit !== null) {
            return max(1, (int) $account->broadcast_daily_limit);
        }

        $providerAllowance = $this->providerValue($account, 'daily_allowance');

        if ($providerAllowance !== null) {
            return max(1, (int) $providerAllowance);
        }

        return max(1, (int) config('app.whatsapp_broadcast_limit_per_day', 2));
    }

    /**
     * A Meta-synced allowance is a rolling 24-hour unique-recipient budget
     * (ADR-0024 DEC-003). Tenant overrides, untiered accounts and Twilio
     * tenants keep the local broadcast-count gate.
     */
    public function usesRecipientBudget(int $gymId): bool
    {
        $account = $this->account($gymId);

        return $account?->isWabaProvider() === true
            && $account->broadcast_limit_source === self::SOURCE_META;
    }

    public function cooldownMinutes(int $gymId): int
    {
        $account = $this->account($gymId);

        if ($account?->broadcast_cooldown_minutes !== null) {
            return max(0, (int) $account->broadcast_cooldown_minutes);
        }

        $providerCooldown = $this->providerValue($account, 'cooldown_minutes');

        if ($providerCooldown !== null) {
            return max(0, (int) $providerCooldown);
        }

        return max(0, (int) config('app.whatsapp_broadcast_cooldown_minutes', 60));
    }

    private function account(int $gymId): ?WhatsAppAccount
    {
        return WhatsAppAccount::query()->where('gym_id', $gymId)->first();
    }

    private function providerValue(?WhatsAppAccount $account, string $key): mixed
    {
        $provider = $account?->getProvider()
            ?? WhatsAppProviderTypeEnum::tryFrom((string) config('services.whatsapp.default_provider', 'waba'))
            ?? WhatsAppProviderTypeEnum::WABA;

        return config("app.whatsapp_broadcast_limits.providers.{$provider->value}.{$key}");
    }
}
