<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the already-validated account and phone-number state changes from a
 * signed Meta webhook envelope.
 *
 * Facts are written only to the tenant resolved from the envelope's WABA id:
 * a phone number is never matched outside that tenant's account. Each write is
 * one atomic update, guarded by the newest event time already applied to that
 * record, so duplicate and older deliveries cannot move state backwards.
 *
 * The local broadcast allowance and cooldown are never written here. The
 * provider messaging-limit tier is stored separately and stays advisory.
 */
final class MetaAccountStateIngestion
{
    /**
     * @param  list<array{kind: string, waba_id: string, time: int, value: string, identifier: string}>  $changes
     * @return int Number of changes that updated persisted state
     */
    public function applyChanges(array $changes): int
    {
        $applied = 0;

        /** @var array<string, WhatsAppAccount|null> $accounts */
        $accounts = [];

        foreach ($changes as $change) {
            $wabaId = $change['waba_id'] ?? '';

            if (! array_key_exists($wabaId, $accounts)) {
                $accounts[$wabaId] = $this->resolveAccount($wabaId);
            }

            $account = $accounts[$wabaId];

            if ($account === null) {
                continue;
            }

            if (in_array($change['kind'], ['phone_name', 'quality_rating'], true)) {
                if ($this->applyToPhone($account, $change)) {
                    $applied++;
                }

                continue;
            }

            if ($this->applyToAccount($account, $change)) {
                $applied++;
            }
        }

        return $applied;
    }

    private function resolveAccount(string $wabaId): ?WhatsAppAccount
    {
        $account = WhatsAppAccount::query()->where('waba_id', $wabaId)->first();

        if ($account === null) {
            Log::warning('WhatsApp account state: unknown WABA id', [
                'waba_id' => WhatsAppSanitizer::maskMessageId($wabaId),
            ]);
        }

        return $account;
    }

    /**
     * @param  array{kind: string, waba_id: string, time: int, value: string, identifier: string}  $change
     */
    private function applyToAccount(WhatsAppAccount $account, array $change): bool
    {
        $attributes = match ($change['kind']) {
            'review_verdict' => [
                'status' => WhatsAppAccountStatusEnum::fromMetaReviewStatus($change['value']),
            ],
            'verification' => [
                'verification_status' => WhatsAppAccountVerificationStatusEnum::fromMetaVerificationStatus($change['value']),
            ],
            'messaging_limit' => [
                'provider_messaging_limit_tier' => WhatsAppMessagingLimitTierEnum::fromMetaValue($change['value']),
            ],
            default => null,
        };

        if ($attributes === null || $this->isStale($account->meta_state_synced_at, $change, $this->accountCurrentValue($account, $change['kind']))) {
            return false;
        }

        $attributes['meta_state_synced_at'] = Carbon::createFromTimestamp($change['time']);

        DB::transaction(static fn (): bool => $account->update($attributes));

        return true;
    }

    /**
     * @param  array{kind: string, waba_id: string, time: int, value: string, identifier: string}  $change
     */
    private function applyToPhone(WhatsAppAccount $account, array $change): bool
    {
        $phone = $this->resolvePhone($account, $change['identifier']);

        if ($phone === null) {
            Log::warning('WhatsApp account state: unknown phone number', [
                'waba_id' => WhatsAppSanitizer::maskMessageId($account->waba_id ?? ''),
                'phone_number' => WhatsAppSanitizer::maskPhoneNumber($change['identifier']),
            ]);

            return false;
        }

        $attributes = match ($change['kind']) {
            'phone_name' => ['friendly_name' => $change['value']],
            'quality_rating' => ['quality_rating' => WhatsAppPhoneNumberQualityRatingEnum::fromMetaValue($change['value'])],
            default => null,
        };

        if ($attributes === null || $this->isStale($phone->meta_state_synced_at, $change, $this->phoneCurrentValue($phone, $change['kind']))) {
            return false;
        }

        $attributes['meta_state_synced_at'] = Carbon::createFromTimestamp($change['time']);

        DB::transaction(static fn (): bool => $phone->update($attributes));

        return true;
    }

    /**
     * Resolve the phone number strictly inside the tenant that owns the WABA.
     * Meta identifies a phone by its display number on these fields, while the
     * app stores it in E.164 form with a leading plus.
     */
    private function resolvePhone(WhatsAppAccount $account, string $identifier): ?WhatsAppPhoneNumber
    {
        $digits = preg_replace('/\D/', '', $identifier) ?? '';
        $e164 = $digits !== '' ? '+' . $digits : '';

        return WhatsAppPhoneNumber::query()
            ->where('whatsapp_account_id', $account->id)
            ->where(static function ($query) use ($identifier, $e164): void {
                $query->where('waba_phone_number_id', $identifier);

                if ($e164 !== '') {
                    $query->orWhere('phone_number', $e164);
                }
            })
            ->first();
    }

    private function accountCurrentValue(WhatsAppAccount $account, string $kind): ?string
    {
        return match ($kind) {
            'review_verdict' => $account->status?->value,
            'verification' => $account->verification_status?->value,
            'messaging_limit' => $account->provider_messaging_limit_tier?->value,
            default => null,
        };
    }

    private function phoneCurrentValue(WhatsAppPhoneNumber $phone, string $kind): ?string
    {
        return match ($kind) {
            'phone_name' => $phone->friendly_name,
            'quality_rating' => $phone->quality_rating?->value,
            default => null,
        };
    }

    /**
     * Forward-only rule: an older event never wins. A repeated event at the
     * newest time with the same value changes nothing, which keeps duplicate
     * deliveries harmless without dropping a different fact that arrived in
     * the same second.
     *
     * @param  array{kind: string, waba_id: string, time: int, value: string, identifier: string}  $change
     */
    private function isStale(?Carbon $syncedAt, array $change, ?string $currentValue): bool
    {
        if ($syncedAt === null) {
            return false;
        }

        $eventTime = $change['time'];

        if ($eventTime < $syncedAt->getTimestamp()) {
            return true;
        }

        return $eventTime === $syncedAt->getTimestamp() && $currentValue === $change['value'];
    }
}
