<?php

declare(strict_types=1);

namespace App\Biometrics\Services;

use App\Biometrics\DTOs\AttendanceCheckInData;
use App\Biometrics\DTOs\AttendanceCheckInResult;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Manual Filament punches enter through the same creator as terminal events.
 *
 * There is no terminal behind a manual punch, so the DTO carries a null device;
 * the creator records manual provenance and the attendance observer remains
 * the only cache-invalidation and broadcast seam (ADR-0018/ADR-0019).
 */
final class ManualAttendancePunchService
{
    public function __construct(
        protected AttendanceCheckInCreator $creator
    ) {}

    public function punch(
        GymMember|Trainer|User $subject,
        int $gymId,
        string $direction,
        ?Carbon $punchTime = null
    ): AttendanceCheckInResult {
        $status = match ($direction) {
            'in' => 0,
            'out' => 1,
            'break' => 2,
            default => throw new InvalidArgumentException('Unknown manual punch direction.'),
        };

        return $this->creator->create(new AttendanceCheckInData(
            subject: $subject,
            gymId: $gymId,
            device: null,
            punchTime: $punchTime ?? now(),
            providerType: 'manual',
            checkInResult: 'granted',
            doorStatus: 'not_applicable',
            shouldCreateAttendance: true,
            isCheckOut: $status === 1,
            punchStatus: $status,
            checkInMethod: 'manual',
        ));
    }
}
