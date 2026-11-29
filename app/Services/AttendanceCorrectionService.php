<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceCorrection;
use App\Models\Attendances;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Applies a manager's correction to an attendance session.
 *
 * The update goes through the ordinary {@see Attendances} write path so the
 * after-commit observer remains the only cache-invalidation and broadcast seam
 * (ADR-0018/ADR-0019). The reason and before/after times are written to the
 * immutable audit table in the same transaction; a failed correction leaves no
 * trace and a successful one always leaves exactly one.
 */
final class AttendanceCorrectionService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function correct(Attendances $attendance, array $data, User $corrector): Attendances
    {
        $reason = trim((string) ($data['reason'] ?? $data['correction_reason'] ?? ''));

        if ($reason === '') {
            throw new InvalidArgumentException('A reason is required to correct attendance.');
        }

        $previousCheckIn = $attendance->check_in_time?->copy();
        $previousCheckOut = $attendance->check_out_time?->copy();

        $checkIn = $this->parseTime($data, 'check_in_time', $previousCheckIn);
        $checkOut = $this->parseTime($data, 'check_out_time', $previousCheckOut);

        if ($checkIn !== null && $checkOut !== null && $checkOut->lessThanOrEqualTo($checkIn)) {
            throw new InvalidArgumentException('The check-out time must be after the check-in time.');
        }

        $changes = [
            'check_in_time' => $checkIn,
            'check_out_time' => $checkOut,
            'status' => $this->resolveStatus($data, $checkIn, $checkOut, $attendance->status),
        ];

        foreach (['attendanceable_id', 'attendanceable_type', 'note'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field];
            }
        }

        DB::transaction(function () use ($attendance, $changes, $corrector, $reason, $previousCheckIn, $previousCheckOut, $checkIn, $checkOut): void {
            AttendanceCorrection::query()->create([
                'attendance_id' => $attendance->id,
                'gym_id' => $attendance->gym_id,
                'corrected_by' => $corrector->id,
                'reason' => $reason,
                'previous_check_in_time' => $previousCheckIn,
                'previous_check_out_time' => $previousCheckOut,
                'new_check_in_time' => $checkIn,
                'new_check_out_time' => $checkOut,
            ]);

            // This is deliberately a plain Eloquent update: the observer on
            // Attendances performs cache invalidation and the gym-private
            // broadcast after the transaction commits.
            $attendance->update($changes);
        });

        return $attendance->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function parseTime(array $data, string $key, ?CarbonInterface $fallback): ?CarbonInterface
    {
        if (! array_key_exists($key, $data)) {
            return $fallback;
        }

        if ($data[$key] === null || $data[$key] === '') {
            return null;
        }

        $parsed = $data[$key] instanceof CarbonInterface ? $data[$key] : Date::parse((string) $data[$key]);

        return $parsed instanceof CarbonInterface ? $parsed : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveStatus(array $data, ?CarbonInterface $checkIn, ?CarbonInterface $checkOut, mixed $fallback): AttendanceStatus
    {
        $currentStatus = $fallback instanceof AttendanceStatus ? $fallback : null;

        if (isset($data['status'])) {
            return $data['status'] instanceof AttendanceStatus
                ? $data['status']
                : AttendanceStatus::tryFrom((string) $data['status']) ?? $currentStatus ?? AttendanceStatus::Present;
        }

        if ($checkIn !== null && $checkOut !== null) {
            return AttendanceStatus::Completed;
        }

        if ($checkIn !== null) {
            return AttendanceStatus::Present;
        }

        return AttendanceStatus::Absent;
    }
}
