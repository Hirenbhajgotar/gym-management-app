<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;

/**
 * Inspects signed Meta webhook envelopes without applying any state.
 */
final class MetaWebhookPayload
{
    /**
     * Extract the account and phone-number state changes that are both
     * recognised and well shaped. Validation happens here, before the
     * controller queues work, so a signed but irrelevant or malformed envelope
     * is acknowledged without dispatching a job.
     *
     * Every returned change is a flat array with `kind`, `waba_id`, `time`,
     * `value` and `identifier` keys. `identifier` is the phone number for
     * phone-scoped changes and the WABA id for account-scoped changes; it is
     * only ever used in masked logs.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{kind: string, waba_id: string, time: int, value: string, identifier: string}>
     */
    public static function extractAccountStateChanges(array $payload): array
    {
        $changes = [];

        $entries = $payload['entry'] ?? null;

        if (! is_array($entries)) {
            return $changes;
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $wabaId = $entry['id'] ?? null;

            if (! is_string($wabaId) || trim($wabaId) === '') {
                continue;
            }

            $time = is_numeric($entry['time'] ?? null) ? (int) $entry['time'] : time();
            $fieldChanges = $entry['changes'] ?? null;

            if (! is_array($fieldChanges)) {
                continue;
            }

            foreach ($fieldChanges as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $field = $change['field'] ?? null;
                $value = $change['value'] ?? null;

                if (! is_string($field) || ! is_array($value)) {
                    continue;
                }

                $extracted = self::extractChange($field, $value, $wabaId, $time);

                if ($extracted !== null) {
                    $changes[] = $extracted;
                }
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}|null
     */
    private static function extractChange(string $field, array $value, string $wabaId, int $time): ?array
    {
        return match ($field) {
            'account_review_update' => self::reviewVerdictChange($value, $wabaId, $time),
            'account_update' => self::verificationChange($value, $wabaId, $time),
            'phone_number_name_update' => self::phoneNameChange($value, $wabaId, $time),
            'phone_number_quality_update' => self::qualityChange($value, $wabaId, $time),
            'business_capability_update' => self::messagingLimitChange($value, $wabaId, $time),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}|null
     */
    private static function reviewVerdictChange(array $value, string $wabaId, int $time): ?array
    {
        $decision = $value['decision'] ?? null;

        if (! is_string($decision)) {
            return null;
        }

        $decision = strtoupper(trim($decision));

        if (! in_array($decision, ['APPROVED', 'REJECTED', 'PENDING', 'DEFERRED'], true)) {
            return null;
        }

        return self::change('review_verdict', $wabaId, $wabaId, $time, $decision);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}|null
     */
    private static function verificationChange(array $value, string $wabaId, int $time): ?array
    {
        if (($value['event'] ?? null) !== 'PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE') {
            return null;
        }

        $info = $value['partner_client_certification_info'] ?? null;

        if (! is_array($info)) {
            return null;
        }

        $status = $info['status'] ?? null;

        if (! is_string($status)) {
            return null;
        }

        $status = strtoupper(trim($status));

        if (! in_array($status, ['APPROVED', 'PENDING', 'FAILED', 'DISCARDED', 'REVOKED'], true)) {
            return null;
        }

        return self::change('verification', $wabaId, $wabaId, $time, $status);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}|null
     */
    private static function phoneNameChange(array $value, string $wabaId, int $time): ?array
    {
        $phoneNumber = self::stringValue($value['display_phone_number'] ?? null);

        if ($phoneNumber === null || ($value['decision'] ?? null) !== 'APPROVED') {
            return null;
        }

        $name = self::stringValue($value['requested_verified_name'] ?? null);

        if ($name === null) {
            return null;
        }

        return self::change('phone_name', $wabaId, $phoneNumber, $time, $name);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}|null
     */
    private static function qualityChange(array $value, string $wabaId, int $time): ?array
    {
        $phoneNumber = self::stringValue($value['display_phone_number'] ?? null);

        if ($phoneNumber === null) {
            return null;
        }

        $rating = WhatsAppPhoneNumberQualityRatingEnum::fromMetaValue(
            $value['quality_rating'] ?? $value['quality_score'] ?? null,
        );

        if ($rating === null) {
            return null;
        }

        return self::change('quality_rating', $wabaId, $phoneNumber, $time, $rating->value);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}|null
     */
    private static function messagingLimitChange(array $value, string $wabaId, int $time): ?array
    {
        $tier = WhatsAppMessagingLimitTierEnum::fromMetaValue(
            $value['max_daily_conversations_per_business'] ?? $value['max_daily_conversation_per_phone'] ?? null,
        );

        if ($tier === null) {
            return null;
        }

        return self::change('messaging_limit', $wabaId, $wabaId, $time, $tier->value);
    }

    /**
     * @return array{kind: string, waba_id: string, time: int, value: string, identifier: string}
     */
    private static function change(string $kind, string $wabaId, string $identifier, int $time, string $value): array
    {
        return [
            'kind' => $kind,
            'waba_id' => $wabaId,
            'time' => $time,
            'value' => $value,
            'identifier' => $identifier,
        ];
    }

    private static function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Whether the envelope contains at least one delivery-status entry:
     * entry -> changes -> field: messages -> value.statuses.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function hasDeliveryStatusChanges(array $payload): bool
    {
        $entries = $payload['entry'] ?? null;

        if (! is_array($entries)) {
            return false;
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $changes = $entry['changes'] ?? null;

            if (! is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (! is_array($value)) {
                    continue;
                }

                $statuses = $value['statuses'] ?? null;

                if (is_array($statuses) && $statuses !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}
