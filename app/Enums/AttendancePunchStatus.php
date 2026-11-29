<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * ADMS ATTLOG punch statuses shared by ingress paths and the session creator.
 *
 * The numeric values are the wire values and must stay stable: members use the
 * direction pair (0/1), staff also use the break and overtime pair (2-5), and
 * eSSL/ZKTeco firmware reports a directionless normal punch as 255.
 */
enum AttendancePunchStatus: int
{
    case CheckIn = 0;
    case CheckOut = 1;
    case BreakOut = 2;
    case BreakIn = 3;
    case OvertimeIn = 4;
    case OvertimeOut = 5;
    case NormalPunch = 255;

    public function isBreak(): bool
    {
        return match ($this) {
            self::BreakOut, self::BreakIn, self::OvertimeIn, self::OvertimeOut => true,
            default => false,
        };
    }

    public function isDirection(): bool
    {
        return $this === self::CheckIn || $this === self::CheckOut;
    }

    public static function isBreakStatus(?int $status): bool
    {
        return $status !== null && (self::tryFrom($status)?->isBreak() ?? false);
    }

    public static function isDirectionStatus(int $status): bool
    {
        return self::tryFrom($status)?->isDirection() ?? false;
    }

    public static function acceptsStaffStatus(int $status): bool
    {
        return self::tryFrom($status) !== null && $status !== self::NormalPunch->value;
    }

    /**
     * A firmware normal punch is an ordinary check-in at the ADMS boundary.
     */
    public static function normalize(int $status): int
    {
        return $status === self::NormalPunch->value ? self::CheckIn->value : $status;
    }
}
