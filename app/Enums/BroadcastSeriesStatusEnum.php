<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Lifecycle state of a standing broadcast series.
 *
 * The stored string values are the API contract with the database; the labels
 * and colors are the presentation contract with the Filament resource.
 */
enum BroadcastSeriesStatusEnum: string implements HasColor, HasLabel
{
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case CANCELLED = 'cancelled';
    case COMPLETED = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::PAUSED => 'Paused',
            self::CANCELLED => 'Cancelled',
            self::COMPLETED => 'Completed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ACTIVE => 'success',
            self::PAUSED => 'warning',
            self::CANCELLED => 'danger',
            self::COMPLETED => 'gray',
        };
    }
}
