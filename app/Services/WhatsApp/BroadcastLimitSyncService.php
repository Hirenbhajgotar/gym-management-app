<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Models\WhatsAppAccount;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Syncs a Meta WABA tenant's messaging-limit tier into its authoritative
 * broadcast allowance.
 *
 * Meta exposes the limit as a rolling 24-hour unique-recipient budget. The
 * allowance column is an integer, so a finite tier maps directly to the budget,
 * an unlimited tier maps to a configured no-cap sentinel and an untiered
 * account clears the override so the provider default applies. The service
 * never writes Twilio tenants and never writes the local cooldown policy. Any
 * failed request, missing credential or absent field leaves the last known
 * values in place.
 */
final class BroadcastLimitSyncService
{
    /**
     * @return array{
     *     success: bool,
     *     skipped?: bool,
     *     synced?: bool,
     *     tier?: string,
     *     allowance?: int|null,
     *     unlimited?: bool,
     *     untiered?: bool,
     *     error?: string
     * }
     */
    public function syncAccount(WhatsAppAccount $account): array
    {
        if (! $account->isWabaProvider()) {
            return [
                'success' => false,
                'skipped' => true,
                'error' => 'Twilio accounts have no readable messaging limit; nothing was synced.',
            ];
        }

        $wabaId = trim((string) $account->waba_id);
        $token = $account->meta_access_token;
        $phoneNumberId = $account->phoneNumber?->waba_phone_number_id;

        if ($wabaId === '' || ! is_string($token) || $token === '' || ! is_string($phoneNumberId) || $phoneNumberId === '') {
            return $this->failure(
                "Meta WABA credentials are incomplete for gym #{$account->gym_id}; a WABA ID, access token and phone number ID are required."
            );
        }

        $field = config()->string(
            'services.whatsapp.messaging_limit.field',
            'whatsapp_business_manager_messaging_limit'
        );

        try {
            $api = new MetaApiClient(new MetaContext($account->gym_id));
            $response = $api->get("/{$phoneNumberId}", ['fields' => $field], $token);
        } catch (Throwable $exception) {
            return $this->failure('Meta messaging limit request failed: ' . $exception->getMessage());
        }

        if (($response['success'] ?? false) !== true) {
            return $this->failure($response['error'] ?? 'Meta messaging limit request failed.');
        }

        $data = $response['data'] ?? null;
        $tier = is_array($data) ? ($data[$field] ?? null) : null;

        if (! is_string($tier) || trim($tier) === '') {
            return $this->failure(
                "Meta messaging limit response did not include {$field}; kept the last known allowance."
            );
        }

        $tier = strtoupper(trim($tier));
        $untieredTier = strtoupper(config()->string('services.whatsapp.messaging_limit.untiered_tier', 'UNTIERED'));
        $unlimitedTier = strtoupper(config()->string('services.whatsapp.messaging_limit.unlimited_tier', 'TIER_UNLIMITED'));

        $syncedAt = now();

        if ($tier === $untieredTier) {
            $account->update(array_merge([
                'broadcast_daily_limit' => null,
                'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_MANUAL,
            ], $this->providerTierAttributes($tier, $syncedAt)));

            return [
                'success' => true,
                'synced' => true,
                'tier' => $tier,
                'allowance' => null,
                'unlimited' => false,
                'untiered' => true,
            ];
        }

        if ($tier === $unlimitedTier) {
            $allowance = max(1, (int) config(
                'services.whatsapp.messaging_limit.unlimited_allowance',
                1000000
            ));
            $unlimited = true;
        } else {
            $tiers = config('services.whatsapp.messaging_limit.tiers', []);
            $budget = is_array($tiers) ? ($tiers[$tier] ?? null) : null;

            if (! is_int($budget) && ! is_numeric($budget)) {
                return $this->failure(
                    "Unrecognised Meta messaging limit tier [{$tier}]; kept the last known allowance."
                );
            }

            $allowance = max(1, (int) $budget);
            $unlimited = false;
        }

        $account->update(array_merge([
            'broadcast_daily_limit' => $allowance,
            'broadcast_limit_source' => BroadcastLimitResolver::SOURCE_META,
        ], $this->providerTierAttributes($tier, $syncedAt)));

        return [
            'success' => true,
            'synced' => true,
            'tier' => $tier,
            'allowance' => $allowance,
            'unlimited' => $unlimited,
            'untiered' => false,
        ];
    }

    /**
     * Persist Meta's provider tier as its own fact, with the ordering timestamp
     * the webhook path also writes. The local allowance attributes are separate.
     *
     * @return array<string, mixed>
     */
    private function providerTierAttributes(string $tier, Carbon $syncedAt): array
    {
        $providerTier = WhatsAppMessagingLimitTierEnum::fromMetaValue($tier);

        if ($providerTier === null) {
            return [];
        }

        return [
            'provider_messaging_limit_tier' => $providerTier,
            'provider_messaging_limit_tier_synced_at' => $syncedAt,
        ];
    }

    /**
     * @return array{success: false, error: string}
     */
    private function failure(string $error): array
    {
        return [
            'success' => false,
            'error' => $error,
        ];
    }
}
