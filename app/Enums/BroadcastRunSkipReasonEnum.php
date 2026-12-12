<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Exact, persisted reasons for a broadcast run that did not go out.
 *
 * The first four cases are gate outcomes: no audience message is sent and the
 * run is recorded as SKIPPED so it never consumes the daily allowance. The last
 * two cases are provider rejections after dispatch; their runs carry the same
 * reason column so an operator can tell an under-delivered send from a skip.
 */
enum BroadcastRunSkipReasonEnum: string implements HasLabel
{
    case RECIPIENT_BUDGET_EXHAUSTED = 'Recipient budget exhausted';
    case DAILY_LIMIT_REACHED = 'Daily broadcast limit reached';
    case COOLDOWN_ACTIVE = 'Cooldown active';
    case PREVIOUS_RUN_SENDING = 'Previous broadcast still sending';
    case INSUFFICIENT_CREDITS = 'Insufficient credits';
    case MESSAGING_LIMIT_REJECTED = 'Provider messaging limit exceeded';
    case THROTTLED = 'Provider throttled the request (429)';

    public function getLabel(): string
    {
        return $this->value;
    }
}
