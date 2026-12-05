<?php

declare(strict_types=1);

namespace App\Services\Biometrics;

use App\DTOs\Biometrics\AttendanceCheckInData;
use App\DTOs\Biometrics\AttendanceCheckInResult;
use App\Enums\AttendancePunchStatus;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;

/**
 * Manual Filament punches enter through the same creator as terminal events.
 *
 * There is no terminal behind a manual punch, so the DTO carries a null device;
 * the creator records manual provenance and the attendance observer remains
 * the only cache-invalidation and broadcast seam (ADR-0018/ADR-0019). Callers
 * pass the shared punch-status enum instead of a direction-to-int mapping here.
 */
final class ManualAttendancePunchService
{
    public function __construct(
        protected AttendanceCheckInCreator $creator
    ) {}

    public function punch(
        GymMember|Trainer|User $subject,
        int $gymId,
        AttendancePunchStatus $status,
        ?Carbon $punchTime = null
    ): AttendanceCheckInResult {
        return $this->creator->create(new AttendanceCheckInData(
            subject: $subject,
            gymId: $gymId,
            device: null,
            punchTime: $punchTime ?? now(),
            providerType: 'manual',
            checkInResult: 'granted',
            doorStatus: 'not_applicable',
            shouldCreateAttendance: true,
            isCheckOut: $status === AttendancePunchStatus::CheckOut,
            punchStatus: $status->value,
            checkInMethod: 'manual',
        ));
    }
}
