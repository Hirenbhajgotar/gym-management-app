<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;
use BackedEnum;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/**
 * Diffs the provider-owned state facts that are worth notifying about.
 *
 * Both the webhook ingestion and the polling sync write these facts through
 * Eloquent model updates, so reading the event's original attributes here keeps
 * the notification decision identical on both paths. A save that changes none
 * of these fields produces no changes and therefore no notice.
 */
final class WhatsAppStateChangeDiff
{
    public const VERIFICATION_LABEL = 'WABA verification';

    /**
     * Verification statuses that represent an actionable Meta verdict worth
     * notifying gym staff about; intermediate states (PENDING, IN_REVIEW) are
     * suppressed so normal review progress does not spam staff.
     *
     * @var list<string>
     */
    private const ACTIONABLE_VERIFICATION_STATUSES = [
        WhatsAppAccountVerificationStatusEnum::VERIFIED->value,
        WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED->value,
        WhatsAppAccountVerificationStatusEnum::REJECTED->value,
        WhatsAppAccountVerificationStatusEnum::EXPIRED->value,
        WhatsAppAccountVerificationStatusEnum::FAILED->value,
    ];

    /**
     * Account-level facts. The messaging-limit tier is Meta's provider budget,
     * never the local broadcast allowance.
     *
     * @var array<string, array{label: string, enum: class-string<BackedEnum>|null}>
     */
    private const ACCOUNT_FIELDS = [
        'verification_status' => [
            'label' => self::VERIFICATION_LABEL,
            'enum' => WhatsAppAccountVerificationStatusEnum::class,
        ],
        'status' => [
            'label' => 'Account review verdict',
            'enum' => WhatsAppAccountStatusEnum::class,
        ],
        'waba_name' => ['label' => 'Account information', 'enum' => null],
        'business_name' => ['label' => 'Account information', 'enum' => null],
        'business_email' => ['label' => 'Account information', 'enum' => null],
        'business_description' => ['label' => 'Account information', 'enum' => null],
        'provider_messaging_limit_tier' => [
            'label' => 'Provider messaging limit',
            'enum' => WhatsAppMessagingLimitTierEnum::class,
        ],
    ];

    /**
     * Phone-number-level facts.
     *
     * @var array<string, array{label: string, enum: class-string<BackedEnum>|null}>
     */
    private const PHONE_FIELDS = [
        'friendly_name' => ['label' => 'Phone number name', 'enum' => null],
        'quality_rating' => [
            'label' => 'Quality rating',
            'enum' => WhatsAppPhoneNumberQualityRatingEnum::class,
        ],
    ];

    /**
     * @return list<array{label: string, previous: string, current: string}>
     */
    public static function forAccount(Model $account): array
    {
        return self::changes($account, self::ACCOUNT_FIELDS);
    }

    /**
     * @return list<array{label: string, previous: string, current: string}>
     */
    public static function forPhone(Model $phone): array
    {
        return self::changes($phone, self::PHONE_FIELDS);
    }

    /**
     * @param  array<string, array{label: string, enum: class-string<BackedEnum>|null}>  $fields
     * @return list<array{label: string, previous: string, current: string}>
     */
    private static function changes(Model $model, array $fields): array
    {
        $changes = [];

        foreach ($fields as $field => $config) {
            $original = self::rawValue($model->getOriginal($field));
            $current = self::rawValue($model->getAttribute($field));

            if ($original === $current) {
                continue;
            }

            if (
                $field === 'verification_status'
                && ! in_array($current, self::ACTIONABLE_VERIFICATION_STATUSES, true)
            ) {
                continue;
            }

            $changes[] = [
                'label' => $config['label'],
                'previous' => self::displayValue($original, $config['enum']),
                'current' => self::displayValue($current, $config['enum']),
            ];
        }

        return $changes;
    }

    private static function rawValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return (string) $value;
    }

    /**
     * @param  class-string<BackedEnum>|null  $enumClass
     */
    private static function displayValue(?string $value, ?string $enumClass): string
    {
        if ($value === null || $value === '') {
            return 'Not set';
        }

        if ($enumClass !== null) {
            $enum = $enumClass::tryFrom($value);

            if ($enum instanceof HasLabel) {
                return $enum->getLabel();
            }
        }

        return $value;
    }
}
