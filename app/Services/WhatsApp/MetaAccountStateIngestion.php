<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppAccountStateChangeKindEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\ValueObjects\WhatsApp\MetaAccountStateChange;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the already-validated account and phone-number state changes from a
 * signed Meta webhook envelope.
 *
 * Facts are written only to the tenant resolved from the envelope's WABA id:
 * a phone number is never matched outside that tenant's account. Each write is
 * one atomic update guarded by that fact's own newest event time, so duplicate
 * and older deliveries cannot move a fact backwards while unrelated facts
 * keep their independent ordering.
 *
 * The local broadcast allowance and cooldown are never written here. The
 * provider messaging-limit tier is stored separately and stays advisory.
 */
final class MetaAccountStateIngestion
{
    /**
     * @param  list<MetaAccountStateChange>  $changes
     * @return int Number of changes that updated persisted state
     */
    public function applyChanges(array $changes): int
    {
        $applied = 0;

        /** @var array<string, WhatsAppAccount|null> $accounts */
        $accounts = [];

        foreach ($changes as $change) {
            $wabaId = $change->wabaId;

            if (! array_key_exists($wabaId, $accounts)) {
                $accounts[$wabaId] = $this->resolveAccount($wabaId);
            }

            $account = $accounts[$wabaId];

            if ($account === null) {
                continue;
            }

            if ($change->kind->isPhoneScoped()) {
                if ($this->applyToPhone($account, $change)) {
                    $applied++;
                }

                continue;
            }

            if ($this->applyToModel($account, $change)) {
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

    private function applyToModel(Model $model, MetaAccountStateChange $change): bool
    {
        $kind = $change->kind;
        $mappedValue = $kind->mapMetaValue($change->value);

        if ($mappedValue === null) {
            return false;
        }

        $field = $kind->field();
        $syncedAtColumn = $kind->syncedAtColumn();
        $currentValue = self::normalise($model->getAttribute($field));
        $newValue = self::normalise($mappedValue);
        $syncedAt = $model->getAttribute($syncedAtColumn);

        if (self::isStale(
            $syncedAt instanceof Carbon ? $syncedAt : null,
            $change->time,
            $currentValue,
            $newValue,
        )) {
            return false;
        }

        DB::transaction(static fn (): bool => $model->update([
            $field => $mappedValue,
            $syncedAtColumn => Carbon::createFromTimestamp($change->time),
        ]));

        if ($kind === WhatsAppAccountStateChangeKindEnum::VERIFICATION && $currentValue !== $newValue) {
            Log::info('WhatsApp verification status changed', [
                'source' => 'webhook',
                'account_id' => $model->getKey(),
                'waba_id' => WhatsAppSanitizer::maskMessageId($change->wabaId),
                'previous' => $currentValue,
                'current' => $newValue,
                'raw_meta_status' => $change->value,
            ]);
        }

        return true;
    }

    private function applyToPhone(WhatsAppAccount $account, MetaAccountStateChange $change): bool
    {
        $phone = $this->resolvePhone($account, $change->identifier);

        if ($phone === null) {
            Log::warning('WhatsApp account state: unknown phone number', [
                'waba_id' => WhatsAppSanitizer::maskMessageId($account->waba_id ?? ''),
                'phone_number' => WhatsAppSanitizer::maskPhoneNumber($change->identifier),
            ]);

            return false;
        }

        return $this->applyToModel($phone, $change);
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

    /**
     * Forward-only rule: an older event never wins. A repeated event at the
     * newest time with the same normalised value changes nothing, so duplicate
     * raw Meta values match their stored enum representation without dropping
     * a different fact that arrived in the same second.
     */
    public static function isStale(?Carbon $syncedAt, int $eventTime, ?string $currentValue, ?string $newValue): bool
    {
        if ($syncedAt === null) {
            return false;
        }

        if ($eventTime < $syncedAt->getTimestamp()) {
            return true;
        }

        return $eventTime === $syncedAt->getTimestamp() && $currentValue === $newValue;
    }

    private static function normalise(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        if ($value === null) {
            return null;
        }

        return (string) $value;
    }
}
