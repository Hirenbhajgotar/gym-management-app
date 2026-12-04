<?php

declare(strict_types=1);

namespace App\Services\Biometrics;

use App\DTOs\Biometrics\AttendanceCheckInData;
use App\DTOs\Biometrics\AttendanceCheckInResult;
use App\Enums\AttendancePunchStatus;
use App\Enums\AttendanceStatus;
use App\Models\Attendances;
use App\Models\User;

/**
 * Staff-only session rules behind the single shared creator ingress (ADR-0019).
 *
 * Members and trainers keep the one-check-in-per-day rule in
 * AttendanceCheckInCreator; a User subject is delegated here for multiple daily
 * sessions, break punches, replay suppression, cross-midnight ownership and the
 * twelve-hour safety guard. Callers never invoke this class directly, and any
 * failure still fails open through the creator's catch/log seam.
 */
final class StaffSessionCreator
{
    /** A repeated punch from the same subject and device inside this window is a replay. */
    private const REPLAY_WINDOW_SECONDS = 30;

    /** An open staff session older than this is closed and flagged for review. */
    private const SESSION_LIMIT_HOURS = 12;

    /**
     * @param  array<string, mixed>  $baseAttributes  the shared attendance row attributes
     */
    public function create(AttendanceCheckInData $data, array $baseAttributes): AttendanceCheckInResult
    {
        /** @var User $subject */
        $subject = $data->subject;

        if ($data->isDenialAudit) {
            /** @var Attendances $audit */
            $audit = $subject->attendances()->create($baseAttributes);
            $audit->load('attendanceable');

            return AttendanceCheckInResult::denied(
                $data->denialReason ?? 'access_denied',
                $audit
            );
        }

        $statusKey = $this->punchStatusKey($data);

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

        // Twelve hours on site without a close is an exception: keep the hours,
        // close the session and flag it for manager review.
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

        if (AttendancePunchStatus::isBreakStatus($data->punchStatus)) {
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
        $attendance = $subject->attendances()->create($this->openingAttributes($data, $baseAttributes, $statusKey));
        $attendance->load('attendanceable');

        return AttendanceCheckInResult::created($attendance);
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

    /**
     * Legacy callers without an ATTLOG status are classified by their intent.
     */
    private function punchStatusKey(AttendanceCheckInData $data): string
    {
        return (string) ($data->punchStatus ?? ($data->isCheckOut ? '1' : '0'));
    }

    private function noteWithReview(?string $existingNote): string
    {
        $message = 'Auto closed by the twelve-hour safety guard; needs review.';

        return ($existingNote ? $existingNote . "\n" : '') . $message;
    }

    /**
     * Only an opening staff session owns a session date. It stays the date of
     * the check-in that opened the session even when the close lands on the
     * next calendar day.
     *
     * @param  array<string, mixed>  $baseAttributes
     * @return array<string, mixed>
     */
    private function openingAttributes(AttendanceCheckInData $data, array $baseAttributes, string $statusKey): array
    {
        return $baseAttributes + [
            'session_date' => $data->punchTime->toDateString(),
            'last_punch_at' => $data->punchTime,
            'last_punch_status' => $statusKey,
            'last_punch_device_id' => $data->device?->id,
        ];
    }
}
