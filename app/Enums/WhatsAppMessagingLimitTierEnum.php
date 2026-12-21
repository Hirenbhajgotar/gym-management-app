<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Meta's rolling 24-hour unique-recipient tier for a WABA.
 *
 * This is a provider fact stored on the WhatsApp account. It is distinct from
 * the local broadcast allowance, whose meaning and storage are unchanged.
 */
enum WhatsAppMessagingLimitTierEnum: string implements HasColor, HasLabel
{
    case TIER_50 = 'TIER_50';
    case TIER_250 = 'TIER_250';
    case TIER_1K = 'TIER_1K';
    case TIER_2K = 'TIER_2K';
    case TIER_10K = 'TIER_10K';
    case TIER_100K = 'TIER_100K';
    case TIER_UNLIMITED = 'TIER_UNLIMITED';
    case TIER_NOT_SET = 'TIER_NOT_SET';
    case UNTIERED = 'UNTIERED';

    public function getLabel(): string
    {
        return match ($this) {
            self::TIER_50 => '50 recipients / 24 hours',
            self::TIER_250 => '250 recipients / 24 hours',
            self::TIER_1K => '1,000 recipients / 24 hours',
            self::TIER_2K => '2,000 recipients / 24 hours',
            self::TIER_10K => '10,000 recipients / 24 hours',
            self::TIER_100K => '100,000 recipients / 24 hours',
            self::TIER_UNLIMITED => 'Unlimited recipients',
            self::TIER_NOT_SET => 'Not set yet',
            self::UNTIERED => 'Untiered',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::TIER_UNLIMITED => 'success',
            self::TIER_NOT_SET, self::UNTIERED => 'gray',
            default => 'info',
        };
    }

    /**
     * Interpret Meta's tier value. Both the documented `TIER_*` strings and
     * the legacy integer budget are accepted. Unknown values are not
     * actionable and must not overwrite a known tier.
     */
    public static function fromMetaValue(mixed $value): ?self
    {
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
            return match ((int) $value) {
                50 => self::TIER_50,
                250 => self::TIER_250,
                1000 => self::TIER_1K,
                2000 => self::TIER_2K,
                10000 => self::TIER_10K,
                100000 => self::TIER_100K,
                -1 => self::TIER_UNLIMITED,
                default => null,
            };
        }

        if (! is_string($value)) {
            return null;
        }

        return self::tryFrom(strtoupper(trim($value)));
    }
}
