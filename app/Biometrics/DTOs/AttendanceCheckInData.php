<?php

declare(strict_types=1);

namespace App\Biometrics\DTOs;

use App\Enums\BiometricTypeEnum;
use App\Models\BiometricDevice;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;

/**
 * A verified punch event handed to the shared attendance check-in creator.
 *
 * Carries the terminal provenance, biometric verification metadata and the
 * explicit per-path policy so every biometric path creates the same record
 * under the one-check-in-per-subject-per-gym-per-day rule for members and
 * trainers. A staff subject (a User with a manager, receptionist or trainer
 * role) instead opens an attendance session; that rule is superseded for staff
 * by ADR-0019. `punchStatus` carries the terminal's ATTLOG status so the shared
 * creator can tell a break punch (2-5) from an in/out punch and apply replay
 * protection; legacy callers leave it null and are classified by `isCheckOut`.
 * A manual Filament punch has no terminal behind it, so `device` is nullable
 * and `checkInMethod` records the manual provenance.
 */
readonly class AttendanceCheckInData
{
    /**
     * @param  GymMember|Trainer|User  $subject  the attendance subject: member, trainer or staff user
     */
    public function __construct(
        public GymMember|Trainer|User $subject,
        public int $gymId,
        public ?BiometricDevice $device,
        public Carbon $punchTime,
        public BiometricTypeEnum|string|null $biometricType = null,
        public ?string $providerType = null,
        public ?float $confidenceScore = null,
        public ?float $livenessScore = null,
        public string $checkInResult = 'granted',
        public string $doorStatus = 'not_applicable',
        public ?Carbon $doorUnlockedAt = null,
        public ?string $offlineId = null,
        public ?Carbon $syncedAt = null,
        public ?string $sourceIp = null,
        public bool $shouldCreateAttendance = true,
        public ?string $note = null,
        public bool $isDenialAudit = false,
        public ?string $denialReason = null,
        public ?string $doorDenialReason = null,
        public bool $isCheckOut = false,
        public ?int $punchStatus = null,
        public string $checkInMethod = 'biometric',
    ) {}
}
