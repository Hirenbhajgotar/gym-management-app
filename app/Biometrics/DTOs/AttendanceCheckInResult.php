<?php

declare(strict_types=1);

namespace App\Biometrics\DTOs;

use App\Enums\AttendanceOutcome;
use App\Models\Attendances;

/**
 * Normalized result of an attendance check-in creation attempt.
 *
 * The outcome is one of `created`, `closed`, `break_recorded`, `ignored`,
 * `denied` or `failed` so callers can feed receipts and broadcasts without
 * knowing how the row was created. `closed` means an existing staff attendance
 * session was completed; `break_recorded` means a break punch was attached to
 * the open session without changing its interval.
 * A `failed` outcome means the write failed after access was granted: it is
 * logged for reconciliation and must not be turned into a denial or a retry.
 * `$reason` is a neutral detail string — it carries denial reasons as well as
 * dedupe and fail-open explanations.
 */
readonly class AttendanceCheckInResult
{
    public function __construct(
        public string $outcome,
        public ?Attendances $attendance,
        public ?string $reason = null,
    ) {}

    public static function created(Attendances $attendance): self
    {
        return new self(outcome: AttendanceOutcome::Created->value, attendance: $attendance);
    }

    public static function closed(Attendances $attendance): self
    {
        return new self(outcome: AttendanceOutcome::Closed->value, attendance: $attendance);
    }

    public static function breakRecorded(Attendances $attendance): self
    {
        return new self(outcome: AttendanceOutcome::BreakRecorded->value, attendance: $attendance);
    }

    public static function ignored(string $reason): self
    {
        return new self(outcome: AttendanceOutcome::Ignored->value, attendance: null, reason: $reason);
    }

    public static function denied(string $reason, ?Attendances $attendance = null): self
    {
        return new self(outcome: AttendanceOutcome::Denied->value, attendance: $attendance, reason: $reason);
    }

    public static function failed(string $reason): self
    {
        return new self(outcome: AttendanceOutcome::Failed->value, attendance: null, reason: $reason);
    }
}
