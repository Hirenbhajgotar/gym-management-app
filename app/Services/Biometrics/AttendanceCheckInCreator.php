<?php

declare(strict_types=1);

namespace App\Services\Biometrics;

use App\DTOs\Biometrics\AttendanceCheckInData;
use App\DTOs\Biometrics\AttendanceCheckInResult;
use App\Enums\AttendanceStatus;
use App\Events\MemberCheckedIn;
use App\Models\Attendances;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The single ingress seam for verified punches.
 *
 * For a member or trainer the one-check-in-per-subject-per-gym-per-day rule
 * (ADR-0017) is enforced with an application-level row lock, so no schema change
 * or unique index is needed. A staff subject (User) is delegated to
 * StaffSessionCreator under ADR-0019. Denial audit rows are written here too
 * (outside the dedupe) so no path creates attendance rows inline. Any failure
 * after access is granted is logged and fails open for every subject type.
 */
class AttendanceCheckInCreator
{
    public function __construct(
        protected ?StaffSessionCreator $staffSessions = null
    ) {
        $this->staffSessions ??= new StaffSessionCreator();
    }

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
                    return $this->staffSessions->create($data, $this->attributesFor($data));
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

                // A manual Filament punch has no terminal to name in the
                // member-facing broadcast; the attendance observer still
                // invalidates caches and refreshes the gym-private reports.
                if ($data->device !== null) {
                    event(new MemberCheckedIn($attendance, $data->device));
                }

                return AttendanceCheckInResult::created($attendance);
            });
        } catch (Throwable $e) {
            // Access has already been granted and the door released. Laravel
            // rolls this nested transaction back to its savepoint, so the
            // caller's receipt transaction is still usable. Log for later
            // reconciliation; never surface a denial or a retry to the device.
            Log::error('Biometric attendance write failed after access was granted', BiometricLogRedactor::redact([
                'gym_id' => $data->gymId,
                'device_id' => $data->device?->id,
                'member_id' => $data->subject->getKey(),
                'subject_type' => get_class($data->subject),
                'is_denial_audit' => $data->isDenialAudit,
                'error' => $e->getMessage(),
            ]));

            return AttendanceCheckInResult::failed('attendance_write_failed');
        }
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
            'check_in_method' => $data->checkInMethod,
            'device_id' => $data->device?->id,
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
