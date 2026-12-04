<?php

declare(strict_types=1);

namespace App\Services\Biometrics;

use App\DTOs\Biometrics\AdmsEventResult;
use App\DTOs\Biometrics\AttendanceCheckInData;
use App\DTOs\Biometrics\DoorControlResult;
use App\Enums\AttendanceOutcome;
use App\Enums\AttendancePunchStatus;
use App\Enums\AttendanceStatus;
use App\Enums\BiometricTypeEnum;
use App\Events\AdmsAccessDenied;
use App\Events\MemberCheckedOut;
use App\Models\Attendances;
use App\Models\BiometricConsent;
use App\Models\BiometricDevice;
use App\Models\BiometricTemplate;
use App\Models\GymMember;
use App\Models\User;
use App\Support\Biometrics\StaffCredentialPolicy;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdmsEventService
{
    public function __construct(
        protected MembershipGuard $membershipGuard,
        protected RedisBiometricCacheService $biometricCache,
        protected FraudDetector $fraudDetector,
        protected DoorControlService $doorControlService,
        protected AttendanceCheckInCreator $attendanceCheckInCreator,
    ) {}

    /**
     * Process a single ADMS attendance push event.
     *
     * @param  int  $status  ATTLOG status: 0=check-in, 1=check-out, 2=break-out, 3=break-in, 4=OT-in, 5=OT-out, 255=normal punch (treated as check-in)
     * @param  int  $verifyMode  0=password, 1=fingerprint, 2=card, 9=palm, 15=face
     */
    public function processEvent(
        BiometricDevice $device,
        string $userId,
        Carbon $timestamp,
        int $status,
        int $verifyMode = 0
    ): AdmsEventResult {
        // Normalize at the ADMS boundary so the push route and Hikvision events
        // share one interpretation of the firmware's normal-punch status.
        $status = $this->normalizeStatus($status);

        // ── Step 1: Resolve the punch subject ──────────
        $subject = $this->resolveSubject($device, $userId);

        if (! $subject) {
            Log::warning('ADMS: Unknown user PIN', [
                'device_id' => $device->id,
                'user_id_hash' => hash('sha256', $userId),
                'gym_id' => $device->gym_id,
            ]);

            return AdmsEventResult::denied('unknown_member');
        }

        // A staff punch never enters the member check-in/check-out state
        // machine: the shared creator owns session opens, closes, breaks and
        // replay suppression for User subjects (ADR-0019 DEC-009).
        if ($subject instanceof User) {
            return $this->processStaffEvent($subject, $device, $timestamp, $status, $verifyMode);
        }

        $gymMember = $subject;

        // ── Step 2: Determine check-in vs check-out ────
        $isCheckOut = $this->shouldCheckOut($status, $gymMember, $device, $timestamp);

        if ($isCheckOut) {
            return $this->processCheckOut($gymMember, $device, $timestamp);
        }

        // Status codes 2-5 are break-out, break-in, OT-in, OT-out.
        // A punch event outside check-in/check-out is acknowledged without an attendance record.
        if (! AttendancePunchStatus::isDirectionStatus($status)) {
            Log::info('ADMS: Non-attendance punch status ignored', BiometricLogRedactor::redact([
                'device_id' => $device->id,
                'user_id' => $userId,
                'status' => $status,
            ]));

            return AdmsEventResult::ignored('status_' . $status);
        }

        // ── Step 3: Membership guard (for check-in) ──────
        $guardResult = $this->membershipGuard->canCheckIn($gymMember);

        if (! $guardResult->allowed) {
            $reason = $guardResult->reason ?? 'access_denied';
            $this->broadcastDenied($device, $gymMember, $reason);

            return AdmsEventResult::denied($reason);
        }

        // ── Step 4: Anti-passback lock (only for check-in) ──
        $lockToken = null;
        $lockAcquired = $this->biometricCache->acquireAntiPassbackLock(
            $device->gym_id,
            $gymMember->id,
            null,
            $lockToken
        );

        if (! $lockAcquired) {
            $this->broadcastDenied($device, $gymMember, 'anti_passback');

            Log::info('ADMS: Anti-passback denied check-in', BiometricLogRedactor::redact([
                'device_id' => $device->id,
                'member_id' => $gymMember->id,
                'gym_id' => $device->gym_id,
            ]));

            return AdmsEventResult::denied('anti_passback');
        }

        // ── Step 5: Fraud velocity inspection ──────────────
        if ($this->fraudDetector->isSuspiciousVelocity($gymMember)) {
            Log::warning('ADMS: Suspicious scan velocity detected', BiometricLogRedactor::redact([
                'member_id' => $gymMember->id,
                'device_id' => $device->id,
            ]));
        }

        try {
            $result = $this->processCheckIn($gymMember, $device, $timestamp, $verifyMode);

            // Door-only devices that do not record attendance should not hold standing cooldown lock
            if (! $device->shouldCreateAttendance() && $lockToken !== null) {
                $this->biometricCache->releaseAntiPassbackLock($device->gym_id, $gymMember->id, $lockToken);
            }

            return $result;
        } catch (Throwable $e) {
            // Transient error in check-in processing — release anti-passback lock with fencing token so subsequent retries are not locked out
            if ($lockToken !== null) {
                $this->biometricCache->releaseAntiPassbackLock($device->gym_id, $gymMember->id, $lockToken);
            }

            throw $e;
        }
    }

    /**
     * Resolve the owner of an ADMS user PIN. Staff credentials are prefixed and
     * point at a User; every other PIN keeps the existing GymMember resolution
     * path so member and trainer behavior cannot drift (ADR-0019 DEC-002).
     */
    private function resolveSubject(BiometricDevice $device, string $userId): GymMember|User|null
    {
        $template = BiometricTemplate::query()
            ->where(function (Builder $q) use ($device): void {
                $q->where('enrolled_by_device_id', $device->id)
                    ->orWhere(function (Builder $unbound): void {
                        $unbound->whereNull('enrolled_by_device_id')->cloudBacked();
                    });
            })
            ->where('template_ref', $userId)
            ->where('gym_id', $device->gym_id)
            ->where('is_active', true)
            ->first();

        if (! $template) {
            $template = BiometricTemplate::findByTemplateRef($device->gym_id, $userId, $device->id);
        }

        if ($template?->user_id !== null) {
            // The template lookup eager loads only the member relation; explicit
            // loading keeps strict-lazy-loading environments (tests) working.
            $template->loadMissing('staff');
            $staff = $template->staff;

            return $staff !== null && $this->staffMayPunch($staff, $device, $userId) ? $staff : null;
        }

        if (str_starts_with($userId, StaffCredentialPolicy::PIN_PREFIX)) {
            $numericId = substr($userId, strlen(StaffCredentialPolicy::PIN_PREFIX));

            if (! ctype_digit($numericId) || (int) $numericId <= 0) {
                return null;
            }

            $staff = User::query()->find((int) $numericId);

            return $staff !== null && $this->staffMayPunch($staff, $device, $userId) ? $staff : null;
        }

        return $this->resolveMember($device, $userId);
    }

    /**
     * A staff credential only authenticates an active staff member who still
     * has consent on record; withdrawal and offboarding both revoke it.
     */
    private function staffMayPunch(User $staff, BiometricDevice $device, string $userId): bool
    {
        if (! StaffCredentialPolicy::isStaffAt($staff, $device->gym_id)) {
            Log::info('ADMS: PIN is not an active staff member of this gym', BiometricLogRedactor::redact([
                'gym_id' => $device->gym_id,
                'user_id' => $userId,
                'staff_user_id' => $staff->id,
            ]));

            return false;
        }

        if (! BiometricConsent::query()
            ->where('gym_id', $device->gym_id)
            ->where('user_id', $staff->id)
            ->whereNull('revoked_at')
            ->exists()) {
            Log::info('ADMS: Staff lacks active biometric consent', BiometricLogRedactor::redact([
                'gym_id' => $device->gym_id,
                'user_id' => $userId,
                'staff_user_id' => $staff->id,
            ]));

            return false;
        }

        return true;
    }

    /**
     * Resolve GymMember from the ADMS user PIN / hardware identifier.
     * Checks device-scoped template_ref first, then falls back to strict positive integer GymMember ID.
     */
    private function resolveMember(BiometricDevice $device, string $userId): ?GymMember
    {
        $member = null;

        // 1. Check device-scoped template_ref first. A null device is only a
        // cloud-backed row: a hardware template orphaned by device deletion may
        // still be held by a terminal this punch did not come from, so matching it
        // here would attribute attendance to a member who never enrolled on this
        // device.
        $template = BiometricTemplate::query()
            ->where(function (Builder $q) use ($device): void {
                $q->where('enrolled_by_device_id', $device->id)
                    ->orWhere(function (Builder $unbound): void {
                        $unbound->whereNull('enrolled_by_device_id')->cloudBacked();
                    });
            })
            ->where('template_ref', $userId)
            ->where('gym_id', $device->gym_id)
            ->where('is_active', true)
            ->first();

        if (! $template) {
            $template = BiometricTemplate::findByTemplateRef($device->gym_id, $userId, $device->id);
        }

        if ($template?->gymMember && $template->gymMember->gym_id === $device->gym_id) {
            $member = $template->gymMember;
        }

        // 2. Fall back to direct member ID only if strictly positive integer
        if (! $member && ctype_digit($userId) && (int) $userId > 0) {
            $member = GymMember::query()
                ->where('gym_id', $device->gym_id)
                ->where('id', (int) $userId)
                ->first();
        }

        if (! $member) {
            return null;
        }

        // Verify member has active biometric consent
        if (! $member->hasActiveBiometricConsent()) {
            Log::info('ADMS: Member lacks active biometric consent', BiometricLogRedactor::redact([
                'gym_id' => $device->gym_id,
                'member_id' => $member->id,
                'user_id' => $userId,
                'user_id_hash' => hash('sha256', $userId),
            ]));

            return null;
        }

        return $member;
    }

    /**
     * Interpret a firmware normal punch as an ordinary check-in punch event.
     */
    private function normalizeStatus(int $status): int
    {
        return AttendancePunchStatus::normalize($status);
    }

    /**
     * Determine whether the event should be treated as a check-out.
     *
     * Status 1 = always check-out.
     * Status 0 (including a normalized normal punch) = check-in, but if the member
     * already has an active (open) attendance on the event date, auto-detect as check-out.
     */
    private function shouldCheckOut(int $status, GymMember $gymMember, BiometricDevice $device, Carbon $timestamp): bool
    {
        // Explicit check-out from device status code
        if ($status === 1) {
            return true;
        }

        // Auto-detect: if member has an open attendance on the event date, treat as check-out
        if ($status === 0) {
            return Attendances::query()
                ->where('gym_id', $device->gym_id)
                ->where('attendanceable_id', $gymMember->id)
                ->where('attendanceable_type', GymMember::class)
                ->whereDate('check_in_time', $timestamp->toDateString())
                ->where('check_in_result', 'granted')
                ->whereNull('check_out_time')
                ->exists();
        }

        return false;
    }

    private function resolveBiometricType(int $verifyMode, BiometricDevice $device): BiometricTypeEnum|string
    {
        return match ($verifyMode) {
            1 => BiometricTypeEnum::Fingerprint,
            2 => BiometricTypeEnum::Card,
            15 => BiometricTypeEnum::Face,
            default => $device->device_type,
        };
    }

    /**
     * Route a staff punch through the shared creator with its raw ATTLOG status.
     *
     * Members and trainers keep the old normalize/auto-checkout path; staff
     * sessions are opened, closed, broken or replayed by the creator itself so
     * ADMS and manual punches follow one set of rules (ADR-0019 DEC-009).
     */
    private function processStaffEvent(
        User $staff,
        BiometricDevice $device,
        Carbon $timestamp,
        int $status,
        int $verifyMode
    ): AdmsEventResult {
        if (! AttendancePunchStatus::acceptsStaffStatus($status)) {
            return AdmsEventResult::ignored('status_' . $status);
        }

        $creation = $this->attendanceCheckInCreator->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $device->gym_id,
            device: $device,
            punchTime: $timestamp,
            biometricType: $this->resolveBiometricType($verifyMode, $device),
            providerType: 'adms',
            confidenceScore: 1.0,
            livenessScore: 1.0,
            checkInResult: 'granted',
            doorStatus: $device->isDoorAccess() ? 'skipped' : 'not_applicable',
            sourceIp: request()->ip(),
            shouldCreateAttendance: $device->shouldCreateAttendance(),
            isCheckOut: $status === AttendancePunchStatus::CheckOut->value,
            punchStatus: $status,
        ));

        // Receipt semantics are deliberately unchanged: an opened or closed
        // session is processed, a stray/replayed/break punch is acknowledged
        // without an attendance-bearing receipt, and a failed write stays
        // fail-open instead of turning into a denial or a terminal retry.
        return match (AttendanceOutcome::fromOutcome($creation->outcome)) {
            AttendanceOutcome::Created => $creation->attendance !== null
                ? AdmsEventResult::checkedIn($creation->attendance)
                : AdmsEventResult::ignored($creation->reason ?? 'ignored'),
            AttendanceOutcome::Closed => $creation->attendance !== null
                ? AdmsEventResult::checkedOut($creation->attendance)
                : AdmsEventResult::ignored($creation->reason ?? 'ignored'),
            AttendanceOutcome::BreakRecorded => AdmsEventResult::ignored('break_recorded'),
            default => AdmsEventResult::ignored($creation->reason ?? 'ignored'),
        };
    }

    private function processCheckIn(
        GymMember $gymMember,
        BiometricDevice $device,
        Carbon $timestamp,
        int $verifyMode = 0
    ): AdmsEventResult {
        $creation = $this->attendanceCheckInCreator->create(new AttendanceCheckInData(
            subject: $gymMember,
            gymId: $device->gym_id,
            device: $device,
            punchTime: $timestamp,
            biometricType: $this->resolveBiometricType($verifyMode, $device),
            providerType: 'adms',
            confidenceScore: 1.0,
            livenessScore: 1.0,
            checkInResult: 'granted',
            doorStatus: $device->isDoorAccess() ? 'skipped' : 'not_applicable',
            sourceIp: request()->ip(),
            shouldCreateAttendance: $device->shouldCreateAttendance(),
        ));

        $attendance = $creation->attendance;

        // Log door event if applicable
        if ($device->isDoorAccess()) {
            $this->doorControlService->logEvent(
                device: $device,
                gymMember: $gymMember,
                attendance: $attendance,
                eventType: 'unlock_granted',
                result: DoorControlResult::skipped()
            );
        }

        return match (AttendanceOutcome::fromOutcome($creation->outcome)) {
            AttendanceOutcome::Created => AdmsEventResult::checkedIn($attendance),
            AttendanceOutcome::Failed => AdmsEventResult::ignored($creation->reason ?? 'attendance_write_failed'),
            default => AdmsEventResult::ignored($creation->reason ?? 'ignored'),
        };
    }

    private function processCheckOut(
        GymMember $gymMember,
        BiometricDevice $device,
        Carbon $timestamp
    ): AdmsEventResult {
        return DB::transaction(function () use ($gymMember, $device, $timestamp) {
            // Find active attendance matching member, gym, and check_in_time <= timestamp
            /** @var Attendances|null $attendance */
            $attendance = Attendances::query()
                ->where('attendanceable_id', $gymMember->id)
                ->where('attendanceable_type', GymMember::class)
                ->where('gym_id', $device->gym_id)
                ->whereNull('check_out_time')
                ->where('check_in_time', '<=', $timestamp)
                ->latest('check_in_time')
                ->lockForUpdate()
                ->first();

            if (! $attendance) {
                return AdmsEventResult::denied('no_active_check_in');
            }

            $attendance->update([
                'check_out_time' => $timestamp,
                'status' => AttendanceStatus::Completed,
            ]);

            broadcast(new MemberCheckedOut($attendance, $device));

            return AdmsEventResult::checkedOut($attendance);
        });
    }

    private function broadcastDenied(BiometricDevice $device, GymMember $gymMember, string $reason): void
    {
        broadcast(new AdmsAccessDenied(
            gymId: $device->gym_id,
            memberId: $gymMember->id,
            memberName: $gymMember->name,
            deviceName: $device->device_name,
            denialReason: $reason,
            timestamp: now()->toIso8601String(),
        ));
    }
}
