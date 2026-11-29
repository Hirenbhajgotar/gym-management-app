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
 * under ADR-0019: the per-day rule does not apply, break punches attach to the
 * open session, a same-status punch from the same device inside thirty seconds
 * is a replay, a session keeps its opening date across midnight and a session
 * older than twelve hours is closed and flagged for review. Denial audit rows
 * are written here too (outside the dedupe) so no path creates attendance rows
 * inline.
 */
class AttendanceCheckInCreator
{
    /** ADMS ATTLOG statuses 2-5 are break punches (ADR-0019 DEC-004). */
    private const BREAK_PUNCH_STATUSES = [2, 3, 4, 5];

    /** A repeated punch from the same subject and device inside this window is a replay (ADR-0019 DEC-005). */
    private const REPLAY_WINDOW_SECONDS = 30;

    /** An open staff session older than this is closed and flagged for review (ADR-0019 DEC-007). */
    private const SESSION_LIMIT_HOURS = 12;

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
     * Open or close a staff attendance session (ADR-0019).
     *
     * Staff are not subject to the one-check-in-per-day rule; the per-day dedupe
     * above applies only to member and trainer subjects. Denial audits still
     * write their closed row and never open a session. Break punches attach to
     * the open session without extending it; a stray check-out or break with no
     * open session is ignored. An explicit check-out or a further verified punch
     * closes the session, the next punch opens a new one, and the twelve-hour
     * guard closes and flags a stale one.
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

        $statusKey = $this->punchStatusKey($data);

        // A network retry repeats a punch before the receipt is consumed. It is
        // not a new session, close or break: compare the last accepted punch of
        // this staff member on this device inside the replay window.
        if ($this->isReplay($data, $statusKey)) {
            return AttendanceCheckInResult::ignored('replayed_punch');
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

        // Twelve hours on site without a close is an exception, not an ordinary
        // session: close it at this punch, keep the hours and flag it for review.
        if ($openSession !== null
            && $data->punchTime->greaterThan(
                $openSession->check_in_time->copy()->addHours(self::SESSION_LIMIT_HOURS)
            )) {
            $openSession->update([
                'check_out_time' => $data->punchTime,
                'status' => AttendanceStatus::Completed,
                'needs_review' => true,
                'note' => $this->noteWithReview($openSession->note),
                'last_punch_at' => $data->punchTime,
                'last_punch_status' => $statusKey,
                'last_punch_device_id' => $data->device?->id,
            ]);
            $openSession = null;
        }

        if ($this->isBreakPunch($data)) {
            if ($openSession === null) {
                return AttendanceCheckInResult::ignored('no_open_staff_session');
            }

            $breaks = $openSession->break_punches ?? [];
            $breaks[] = [
                'status' => $data->punchStatus,
                'at' => $data->punchTime->toIso8601String(),
                'device_id' => $data->device?->id,
            ];
            $openSession->update([
                'break_punches' => $breaks,
                'last_punch_at' => $data->punchTime,
                'last_punch_status' => $statusKey,
                'last_punch_device_id' => $data->device?->id,
            ]);
            $openSession->load('attendanceable');

            return AttendanceCheckInResult::breakRecorded($openSession);
        }

        if ($data->isCheckOut || $openSession !== null) {
            if ($openSession === null) {
                return AttendanceCheckInResult::ignored('no_open_staff_session');
            }

            $openSession->update([
                'check_out_time' => $data->punchTime,
                'status' => AttendanceStatus::Completed,
                'last_punch_at' => $data->punchTime,
                'last_punch_status' => $statusKey,
                'last_punch_device_id' => $data->device?->id,
            ]);
            $openSession->load('attendanceable');

            return AttendanceCheckInResult::closed($openSession);
        }

        /** @var Attendances $attendance */
        $attendance = $subject->attendances()->create($this->attributesFor($data, $statusKey));
        $attendance->load('attendanceable');

        return AttendanceCheckInResult::created($attendance);
    }

    private function isBreakPunch(AttendanceCheckInData $data): bool
    {
        return $data->punchStatus !== null
            && in_array($data->punchStatus, self::BREAK_PUNCH_STATUSES, true);
    }

    /**
     * Legacy callers without an ATTLOG status are classified by their intent.
     */
    private function punchStatusKey(AttendanceCheckInData $data): string
    {
        return (string) ($data->punchStatus ?? ($data->isCheckOut ? '1' : '0'));
    }

    private function isReplay(AttendanceCheckInData $data, string $statusKey): bool
    {
        return Attendances::query()
            ->where('gym_id', $data->gymId)
            ->where('attendanceable_id', $data->subject->getKey())
            ->where('attendanceable_type', get_class($data->subject))
            ->whereNotNull('last_punch_at')
            ->whereBetween('last_punch_at', [
                $data->punchTime->copy()->subSeconds(self::REPLAY_WINDOW_SECONDS),
                $data->punchTime->copy()->addSeconds(self::REPLAY_WINDOW_SECONDS),
            ])
            ->where('last_punch_status', $statusKey)
            ->where('last_punch_device_id', $data->device?->id)
            ->exists();
    }

    private function noteWithReview(?string $existingNote): string
    {
        $message = 'Auto closed by the twelve-hour safety guard; needs review.';

        return ($existingNote ? $existingNote . "\n" : '') . $message;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributesFor(AttendanceCheckInData $data, ?string $punchStatusKey = null): array
    {
        $attributes = [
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

        // Only an opening staff session owns a session date. It stays the date
        // of the check-in that opened the session even when the close lands on
        // the next calendar day; member and trainer rows keep their old shape.
        if ($data->subject instanceof User && ! $data->isDenialAudit) {
            $attributes['session_date'] = $data->punchTime->toDateString();
            $attributes['last_punch_at'] = $data->punchTime;
            $attributes['last_punch_status'] = $punchStatusKey ?? $this->punchStatusKey($data);
            $attributes['last_punch_device_id'] = $data->device?->id;
        }

        return $attributes;
    }
}
