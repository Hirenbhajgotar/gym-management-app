<?php

declare(strict_types=1);

namespace App\Biometrics\Services;

use App\Biometrics\DTOs\AttendanceCheckInData;
use App\Biometrics\DTOs\AttendanceCheckInResult;
use App\Enums\AttendanceStatus;
use App\Events\MemberCheckedIn;
use App\Models\Attendances;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Opens an attendance record from a verified punch event.
 *
 * Shared by the biometric paths so the check-in rules live in one place. For a
 * member or trainer the one-check-in-per-subject-per-gym-per-day rule (ADR-0017)
 * is enforced with an application-level row lock, so no schema change or unique
 * index is needed. A staff subject (User) instead opens an attendance session
 * under ADR-0019: the per-day rule does not apply and sessions are closed on
 * check-out. Denial audit rows are written here too (outside the dedupe) so no
 * path creates attendance rows inline.
 */
class AttendanceCheckInCreator
{
    public function create(AttendanceCheckInData $data): AttendanceCheckInResult
    {
        if (! $data->shouldCreateAttendance) {
            return AttendanceCheckInResult::ignored('access_granted_no_attendance');
        }

        try {
            return DB::transaction(function () use ($data): AttendanceCheckInResult {
                $subject = $data->subject;

                // Lock the subject row: it exists even before the first check-in
                // is written, so concurrent punches cannot both open a record for
                // the same subject. Every path locks the same row before checking.
                $subject->newQuery()
                    ->whereKey($subject->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($subject instanceof User) {
                    return $this->createStaffSession($data);
                }

                // A denial audit row is not a check-in: it must never be deduped
                // against, nor suppressed by, the one-per-day check-in rule.
                if (! $data->isDenialAudit) {
                    $alreadyCheckedIn = Attendances::query()
                        ->where('gym_id', $data->gymId)
                        ->where('attendanceable_id', $subject->getKey())
                        ->where('attendanceable_type', get_class($subject))
                        ->whereDate('check_in_time', $data->punchTime->toDateString())
                        ->whereIn('check_in_result', ['granted', 'suspicious', 'pending_review'])
                        ->exists();

                    if ($alreadyCheckedIn) {
                        return AttendanceCheckInResult::ignored('duplicate_check_in');
                    }
                }

                /** @var Attendances $attendance */
                $attendance = $subject->attendances()->create($this->attributesFor($data));

                $attendance->load('attendanceable');

                if ($data->isDenialAudit) {
                    return AttendanceCheckInResult::denied(
                        $data->denialReason ?? 'access_denied',
                        $attendance
                    );
                }

                event(new MemberCheckedIn($attendance, $data->device));

                return AttendanceCheckInResult::created($attendance);
            });
        } catch (Throwable $e) {
            // Access has already been granted and the door released. Laravel
            // rolls this nested transaction back to its savepoint, so the
            // caller's receipt transaction is still usable. Log for later
            // reconciliation; never surface a denial or a retry to the device.
            Log::error('Biometric attendance write failed after access was granted', BiometricLogRedactor::redact([
                'gym_id' => $data->gymId,
                'device_id' => $data->device->id,
                'member_id' => $data->subject->getKey(),
                'subject_type' => get_class($data->subject),
                'is_denial_audit' => $data->isDenialAudit,
                'error' => $e->getMessage(),
            ]));

            return AttendanceCheckInResult::failed('attendance_write_failed');
        }
    }

    /**
     * Open or close a staff attendance session (ADR-0019).
     *
     * Staff are not subject to the one-check-in-per-day rule; the per-day dedupe
     * above applies only to member and trainer subjects. Denial audits still
     * write their closed row and never open a session. An explicit check-out,
     * or a further verified punch while a session is open, closes that session;
     * the next verified punch after a close opens a new one.
     */
    private function createStaffSession(AttendanceCheckInData $data): AttendanceCheckInResult
    {
        $subject = $data->subject;

        if ($data->isDenialAudit) {
            /** @var Attendances $audit */
            $audit = $subject->attendances()->create($this->attributesFor($data));
            $audit->load('attendanceable');

            return AttendanceCheckInResult::denied(
                $data->denialReason ?? 'access_denied',
                $audit
            );
        }

        /** @var Attendances|null $openSession */
        $openSession = Attendances::query()
            ->where('gym_id', $data->gymId)
            ->where('attendanceable_id', $subject->getKey())
            ->where('attendanceable_type', get_class($subject))
            ->whereNull('check_out_time')
            ->whereIn('check_in_result', ['granted', 'suspicious', 'pending_review'])
            ->latest('check_in_time')
            ->first();

        if ($data->isCheckOut || $openSession !== null) {
            if ($openSession === null) {
                return AttendanceCheckInResult::ignored('no_open_staff_session');
            }

            $openSession->update([
                'check_out_time' => $data->punchTime,
                'status' => AttendanceStatus::Completed,
            ]);
            $openSession->load('attendanceable');

            return AttendanceCheckInResult::closed($openSession);
        }

        /** @var Attendances $attendance */
        $attendance = $subject->attendances()->create($this->attributesFor($data));
        $attendance->load('attendanceable');

        return AttendanceCheckInResult::created($attendance);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesFor(AttendanceCheckInData $data): array
    {
        return [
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
        ];
    }
}
