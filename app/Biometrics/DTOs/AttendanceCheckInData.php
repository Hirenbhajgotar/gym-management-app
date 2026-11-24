<?php

declare(strict_types=1);

namespace App\Biometrics\DTOs;

use App\Enums\BiometricTypeEnum;
use App\Models\BiometricDevice;
use App\Models\GymMember;
use Carbon\Carbon;

/**
 * A verified punch event handed to the shared attendance check-in creator.
 *
 * Carries the terminal provenance, biometric verification metadata and the
 * explicit per-path policy so every biometric path creates the same record
 * under the same one-check-in-per-member-per-gym-per-day rule.
 */
readonly class AttendanceCheckInData
{
    public function __construct(
        public GymMember $member,
        public int $gymId,
        public BiometricDevice $device,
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
    ) {}
}
