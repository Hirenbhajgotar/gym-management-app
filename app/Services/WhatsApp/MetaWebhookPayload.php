<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppAccountStateChangeKindEnum;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;
use App\ValueObjects\WhatsApp\MetaAccountStateChange;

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
     * Each returned change carries the phone number for phone-scoped changes
     * and the WABA id for account-scoped changes. The identifier resolves the
     * phone number inside the owning tenant and is masked in logs.
     *
     * @param  array<string, mixed>  $payload
     * @return list<MetaAccountStateChange>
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
     */
    private static function extractChange(string $field, array $value, string $wabaId, int $time): ?MetaAccountStateChange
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
     */
    private static function reviewVerdictChange(array $value, string $wabaId, int $time): ?MetaAccountStateChange
    {
        $decision = $value['decision'] ?? null;

        if (! is_string($decision)) {
            return null;
        }

        $decision = strtoupper(trim($decision));

        if (! WhatsAppAccountStatusEnum::isRecognisedMetaStatus($decision)) {
            return null;
        }

        return self::change(WhatsAppAccountStateChangeKindEnum::REVIEW_VERDICT, $wabaId, $wabaId, $time, $decision);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function verificationChange(array $value, string $wabaId, int $time): ?MetaAccountStateChange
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

        if (! WhatsAppAccountVerificationStatusEnum::isRecognisedMetaStatus($status)) {
            return null;
        }

        return self::change(WhatsAppAccountStateChangeKindEnum::VERIFICATION, $wabaId, $wabaId, $time, $status);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function phoneNameChange(array $value, string $wabaId, int $time): ?MetaAccountStateChange
    {
        $phoneNumber = self::stringValue($value['display_phone_number'] ?? null);

        if ($phoneNumber === null || ($value['decision'] ?? null) !== 'APPROVED') {
            return null;
        }

        $name = self::stringValue($value['requested_verified_name'] ?? null);

        if ($name === null) {
            return null;
        }

        return self::change(WhatsAppAccountStateChangeKindEnum::PHONE_NAME, $wabaId, $phoneNumber, $time, $name);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function qualityChange(array $value, string $wabaId, int $time): ?MetaAccountStateChange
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

        return self::change(WhatsAppAccountStateChangeKindEnum::QUALITY_RATING, $wabaId, $phoneNumber, $time, $rating->value);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function messagingLimitChange(array $value, string $wabaId, int $time): ?MetaAccountStateChange
    {
        $tier = WhatsAppMessagingLimitTierEnum::fromMetaValue(
            $value['max_daily_conversations_per_business'] ?? $value['max_daily_conversation_per_phone'] ?? null,
        );

        if ($tier === null) {
            return null;
        }

        return self::change(WhatsAppAccountStateChangeKindEnum::MESSAGING_LIMIT, $wabaId, $wabaId, $time, $tier->value);
    }

    private static function change(
        WhatsAppAccountStateChangeKindEnum $kind,
        string $wabaId,
        string $identifier,
        int $time,
        string $value,
    ): MetaAccountStateChange {
        return new MetaAccountStateChange($kind, $wabaId, $time, $value, $identifier);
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
