<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Meta's quality rating for a business phone number.
 *
 * This is a phone-number fact reported by Meta. It never drives a local send
 * gate; Meta remains the enforcer of quality and throughput.
 */
enum WhatsAppPhoneNumberQualityRatingEnum: string implements HasColor, HasLabel
{
    case GREEN = 'green';
    case YELLOW = 'yellow';
    case RED = 'red';
    case UNKNOWN = 'unknown';

    public function getLabel(): string
    {
        return match ($this) {
            self::GREEN => 'Green',
            self::YELLOW => 'Yellow',
            self::RED => 'Red',
            self::UNKNOWN => 'Unknown',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::GREEN => 'success',
            self::YELLOW => 'warning',
            self::RED => 'danger',
            self::UNKNOWN => 'gray',
        };
    }

    /**
     * Interpret Meta's `quality_rating` / `quality_score` value. Unrecognised
     * values are not actionable and must not overwrite a known rating.
     */
    public static function fromMetaValue(mixed $value): ?self
    {
        if (! is_string($value)) {
            return null;
        }

        return self::tryFrom(strtolower(trim($value)));
    }
}
