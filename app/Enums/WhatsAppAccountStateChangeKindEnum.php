<?php

declare(strict_types=1);

namespace App\Enums;

use BackedEnum;

/**
 * The provider-owned facts that can arrive from the Meta state webhook.
 *
 * Each case owns the persisted attribute it writes and the mapping from the
 * provider's raw value to that attribute's stored representation, so the
 * webhook payload, ingestion and ordering guard all share one definition.
 */
enum WhatsAppAccountStateChangeKindEnum: string
{
    case REVIEW_VERDICT = 'review_verdict';
    case VERIFICATION = 'verification';
    case MESSAGING_LIMIT = 'messaging_limit';
    case PHONE_NAME = 'phone_name';
    case QUALITY_RATING = 'quality_rating';

    public function isPhoneScoped(): bool
    {
        return match ($this) {
            self::PHONE_NAME, self::QUALITY_RATING => true,
            self::REVIEW_VERDICT, self::VERIFICATION, self::MESSAGING_LIMIT => false,
        };
    }

    public function field(): string
    {
        return match ($this) {
            self::REVIEW_VERDICT => 'status',
            self::VERIFICATION => 'verification_status',
            self::MESSAGING_LIMIT => 'provider_messaging_limit_tier',
            self::PHONE_NAME => 'friendly_name',
            self::QUALITY_RATING => 'quality_rating',
        };
    }

    public function syncedAtColumn(): string
    {
        return $this->field() . '_synced_at';
    }

    public function mapMetaValue(string $value): BackedEnum|string|null
    {
        return match ($this) {
            self::REVIEW_VERDICT => WhatsAppAccountStatusEnum::fromMetaReviewStatus($value),
            self::VERIFICATION => WhatsAppAccountVerificationStatusEnum::tryFromMetaVerificationStatus($value),
            self::MESSAGING_LIMIT => WhatsAppMessagingLimitTierEnum::fromMetaValue($value),
            self::PHONE_NAME => $value,
            self::QUALITY_RATING => WhatsAppPhoneNumberQualityRatingEnum::fromMetaValue($value),
        };
    }
}
