<?php

declare(strict_types=1);

namespace App\Biometrics\DTOs;

use App\Models\Attendances;

/**
 * Normalized result of an attendance check-in creation attempt.
 *
 * The outcome is one of `created`, `ignored` or `denied` so callers can feed
 * receipts and broadcasts without knowing how the row was created.
 */
readonly class AttendanceCheckInResult
{
    public function __construct(
        public string $outcome,
        public ?Attendances $attendance,
        public ?string $denialReason = null,
    ) {}

    public static function created(Attendances $attendance): self
    {
        return new self(outcome: 'created', attendance: $attendance, denialReason: null);
    }

    public static function ignored(string $reason): self
    {
        return new self(outcome: 'ignored', attendance: null, denialReason: $reason);
    }

    public static function denied(string $reason, ?Attendances $attendance = null): self
    {
        return new self(outcome: 'denied', attendance: $attendance, denialReason: $reason);
    }
}
