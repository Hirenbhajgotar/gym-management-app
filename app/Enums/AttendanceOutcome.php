<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Outcomes produced by the single attendance creation seam and consumed by
 * receipts/broadcasts. The string values are part of the public DTO contract.
 */
enum AttendanceOutcome: string
{
    case Created = 'created';
    case Closed = 'closed';
    case BreakRecorded = 'break_recorded';
    case Ignored = 'ignored';
    case Denied = 'denied';
    case Failed = 'failed';

    public static function fromOutcome(string $outcome): self
    {
        return self::tryFrom($outcome) ?? self::Ignored;
    }
}
