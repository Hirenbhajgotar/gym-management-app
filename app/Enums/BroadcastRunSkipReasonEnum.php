<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Exact, persisted reasons for a broadcast run that did not go out.
 *
 * The gate outcomes below record a SKIPPED run so no audience message is sent
 * and the run never consumes the daily allowance. The "no recipients" outcome
 * is a series-level gate that advances the series instead of retrying the same
 * empty audience forever. The provider rejections after dispatch carry the
 * same reason column so an operator can tell an under-delivered send from a
 * skip.
 */
enum BroadcastRunSkipReasonEnum: string implements HasLabel
{
    case RECIPIENT_BUDGET_EXHAUSTED = 'Recipient budget exhausted';
    case DAILY_LIMIT_REACHED = 'Daily broadcast limit reached';
    case COOLDOWN_ACTIVE = 'Cooldown active';
    case PREVIOUS_RUN_SENDING = 'Previous broadcast still sending';
    case INSUFFICIENT_CREDITS = 'Insufficient credits';
    case NO_RECIPIENTS = 'No recipients matched the audience';
    case MESSAGING_LIMIT_REJECTED = 'Provider messaging limit exceeded';
    case THROTTLED = 'Provider throttled the request (429)';

    public function getLabel(): string
    {
        return $this->value;
    }
}
