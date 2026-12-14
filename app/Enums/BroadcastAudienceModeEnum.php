<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How a broadcast series resolves its recipients: through the composer's
 * audience filters, or through an explicit member selection.
 */
enum BroadcastAudienceModeEnum: string implements HasLabel
{
    case FILTER = 'filter';
    case MEMBER = 'member';

    public function getLabel(): string
    {
        return match ($this) {
            self::FILTER => 'Audience filter',
            self::MEMBER => 'Selected members',
        };
    }
}
