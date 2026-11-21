<?php

declare(strict_types=1);

namespace App\Biometrics\Services;

use App\Biometrics\DTOs\AttendanceCheckInData;
use App\Biometrics\DTOs\AttendanceCheckInResult;
use App\Enums\AttendanceStatus;
use App\Events\MemberCheckedIn;
use App\Models\Attendances;
use App\Models\GymMember;
use Illuminate\Support\Facades\DB;

/**
 * Opens an attendance check-in from a verified punch event.
 *
 * Shared by the biometric paths so the one-check-in-per-member-per-gym-per-day
 * rule lives in one place. The rule is enforced with an application-level row
 * lock, so no schema change or unique index is needed. Denial audit rows are
 * also written here (outside the check-in dedupe) so no path creates rows inline.
 */
class AttendanceCheckInCreator
{
    public function create(AttendanceCheckInData $data): AttendanceCheckInResult
    {
        // Door-only devices release access but deliberately record no attendance.
        if (! $data->shouldCreateAttendance) {
            return AttendanceCheckInResult::ignored('access_granted_no_attendance');
        }

        return DB::transaction(function () use ($data): AttendanceCheckInResult {
            // Lock the member row: it exists even before the first check-in is
            // written, so concurrent punches cannot both open a record for the
            // same member. Every path locks this same row before checking.
            GymMember::query()
                ->whereKey($data->member->id)
                ->lockForUpdate()
                ->first();

            // A denial audit row is not a check-in: it must never be deduped
            // against, nor suppressed by, the one-per-day check-in rule.
            if (! $data->isDenialAudit) {
                $alreadyCheckedIn = Attendances::query()
                    ->where('gym_id', $data->gymId)
                    ->where('attendanceable_id', $data->member->id)
                    ->where('attendanceable_type', GymMember::class)
                    ->whereDate('check_in_time', $data->punchTime->toDateString())
                    ->whereIn('check_in_result', ['granted', 'suspicious', 'pending_review'])
                    ->exists();

                if ($alreadyCheckedIn) {
                    return AttendanceCheckInResult::ignored('duplicate_check_in');
                }
            }

            /** @var Attendances $attendance */
            $attendance = $data->member->attendances()->create([
                'gym_id' => $data->gymId,
                'check_in_time' => $data->punchTime,
                'check_out_time' => $data->isDenialAudit ? now() : null,
                'status' => $data->isDenialAudit ? AttendanceStatus::Absent : AttendanceStatus::Present,
                'check_in_method' => 'biometric',
                'device_id' => $data->device->id,
                'biometric_type' => $data->biometricType,
                'provider_type' => $data->providerType,
                'confidence_score' => $data->confidenceScore,
                'liveness_score' => $data->livenessScore,
                'check_in_result' => $data->checkInResult,
                'door_status' => $data->doorStatus,
                'door_unlocked_at' => $data->doorUnlockedAt,
                'offline_id' => $data->offlineId,
                'synced_at' => $data->syncedAt,
                'check_in_ip' => $data->sourceIp,
                'note' => $data->note,
                'denial_reason' => $data->denialReason,
                'door_denial_reason' => $data->doorDenialReason,
            ]);

            $attendance->load('attendanceable');

            if ($data->isDenialAudit) {
                // Audit rows are not admissions: no MemberCheckedIn broadcast.
                return AttendanceCheckInResult::denied(
                    $data->denialReason ?? 'access_denied',
                    $attendance
                );
            }

            event(new MemberCheckedIn($attendance, $data->device));

            return AttendanceCheckInResult::created($attendance);
        });
    }
}
