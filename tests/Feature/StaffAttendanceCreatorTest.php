<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\Biometrics\AttendanceCheckInData;
use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Events\MemberCheckedIn;
use App\Models\Attendances;
use App\Models\BiometricDevice;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use App\Services\Biometrics\AttendanceCheckInCreator;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Creator-seam contract for ticket #385: the shared attendance creator accepts
 * a staff subject, opens an attendance session and closes it on check-out,
 * while member/trainer, denial-audit and fail-open behavior stay unchanged.
 *
 * Assertions read observable attendance rows and receipt outcomes only — never
 * which internal class or query the creator used.
 */
class StaffAttendanceCreatorTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_a_staff_check_in_opens_an_attendance_session(): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym, DefaultRole::MANAGER);
        $device = BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);
        $punchTime = now()->setSeconds(0);

        $result = (new AttendanceCheckInCreator())->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $device,
            punchTime: $punchTime,
        ));

        $this->assertSame('created', $result->outcome);
        $session = $result->attendance;
        $this->assertNotNull($session);
        $this->assertSame(User::class, $session->attendanceable_type);
        $this->assertSame($staff->id, $session->attendanceable_id);
        $this->assertSame($gym->id, $session->gym_id);
        $this->assertSame($punchTime->toDateTimeString(), $session->check_in_time->toDateTimeString());
        $this->assertNull($session->check_out_time);
        $this->assertSame(AttendanceStatus::Present, $session->status);
        $this->assertSame('granted', $session->check_in_result);

        $this->assertSame(1, $this->staffSessions($staff)->count());
    }

    public function test_a_staff_check_out_closes_the_open_session_without_writing_another(): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym, DefaultRole::RECEPTIONIST);
        $device = BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);
        $creator = new AttendanceCheckInCreator();
        $checkInTime = now()->subHours(2)->setSeconds(0);

        $opened = $creator->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $device,
            punchTime: $checkInTime,
        ));
        $this->assertSame('created', $opened->outcome);

        $checkOutTime = $checkInTime->copy()->addHours(2);
        $closed = $creator->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $device,
            punchTime: $checkOutTime,
            isCheckOut: true,
        ));

        $this->assertSame('closed', $closed->outcome);
        $this->assertNotNull($closed->attendance);
        $this->assertSame($opened->attendance?->id, $closed->attendance->id);
        $this->assertSame($checkOutTime->toDateTimeString(), $closed->attendance->check_out_time->toDateTimeString());
        $this->assertSame(AttendanceStatus::Completed, $closed->attendance->status);
        $this->assertSame($checkInTime->toDateTimeString(), $closed->attendance->check_in_time->toDateTimeString());
        $this->assertSame(1, $this->staffSessions($staff)->count());
    }

    public function test_a_later_staff_punch_opens_a_second_session_after_a_close(): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym, DefaultRole::TRAINER);
        $device = BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);
        $creator = new AttendanceCheckInCreator();
        $morning = now()->subHours(6)->setSeconds(0);

        $creator->create(new AttendanceCheckInData(
            subject: $staff, gymId: $gym->id, device: $device, punchTime: $morning,
        ));
        $creator->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $device,
            punchTime: $morning->copy()->addHours(3),
            isCheckOut: true,
        ));
        $afternoon = $creator->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $device,
            punchTime: $morning->copy()->addHours(5),
        ));

        $this->assertSame('created', $afternoon->outcome);
        $sessions = $this->staffSessions($staff)->orderBy('check_in_time')->get();
        $this->assertCount(2, $sessions);
        $this->assertNull($sessions->last()->check_out_time);
        $this->assertSame(AttendanceStatus::Present, $sessions->last()->status);
        $this->assertNotNull($sessions->first()->check_out_time);
    }

    public function test_a_staff_denial_audit_row_does_not_open_a_session_or_broadcast(): void
    {
        Event::fake([MemberCheckedIn::class]);

        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym, DefaultRole::MANAGER);
        $device = BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);

        $result = (new AttendanceCheckInCreator())->create(new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $device,
            punchTime: now()->setSeconds(0),
            checkInResult: 'denied',
            isDenialAudit: true,
            denialReason: 'access_denied',
        ));

        $this->assertSame('denied', $result->outcome);
        $this->assertSame('access_denied', $result->reason);
        $audit = $result->attendance;
        $this->assertNotNull($audit);
        $this->assertSame(User::class, $audit->attendanceable_type);
        $this->assertSame($staff->id, $audit->attendanceable_id);
        $this->assertSame(AttendanceStatus::Absent, $audit->status);
        $this->assertNotNull($audit->check_out_time);
        $this->assertSame('access_denied', $audit->denial_reason);
        $this->assertSame(0, $this->staffSessions($staff)
            ->whereNull('check_out_time')
            ->count());
        Event::assertNotDispatched(MemberCheckedIn::class);
    }

    public function test_member_check_in_keeps_one_per_day_and_broadcasts(): void
    {
        Event::fake([MemberCheckedIn::class]);

        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $device = BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);
        $creator = new AttendanceCheckInCreator();
        $punchTime = now()->setSeconds(0);

        $first = $creator->create(new AttendanceCheckInData(
            subject: $member, gymId: $gym->id, device: $device, punchTime: $punchTime,
        ));
        $second = $creator->create(new AttendanceCheckInData(
            subject: $member,
            gymId: $gym->id,
            device: $device,
            punchTime: $punchTime->copy()->addHour(),
        ));

        $this->assertSame('created', $first->outcome);
        $this->assertSame('ignored', $second->outcome);
        $this->assertSame('duplicate_check_in', $second->reason);
        $this->assertSame(1, Attendances::query()
            ->where('attendanceable_type', GymMember::class)
            ->where('attendanceable_id', $member->id)
            ->count());
        Event::assertDispatchedTimes(MemberCheckedIn::class, 1);
    }

    public function test_trainer_check_in_keeps_one_per_day_and_stays_type_scoped(): void
    {
        $gym = Gym::factory()->create();
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id]);
        $device = BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);
        $creator = new AttendanceCheckInCreator();
        $punchTime = now()->setSeconds(0);

        $first = $creator->create(new AttendanceCheckInData(
            subject: $trainer, gymId: $gym->id, device: $device, punchTime: $punchTime,
        ));
        $second = $creator->create(new AttendanceCheckInData(
            subject: $trainer,
            gymId: $gym->id,
            device: $device,
            punchTime: $punchTime->copy()->addHour(),
        ));

        $this->assertSame('created', $first->outcome);
        $this->assertSame('ignored', $second->outcome);
        $this->assertSame(Trainer::class, $first->attendance?->attendanceable_type);
        $this->assertSame(1, Attendances::query()
            ->where('attendanceable_type', Trainer::class)
            ->where('attendanceable_id', $trainer->id)
            ->count());
    }

    private function staffMember(Gym $gym, DefaultRole $role): User
    {
        $staff = User::factory()->create();
        $gym->users()->attach($staff, ['role' => $role->value]);

        return $staff;
    }

    private function staffSessions(User $staff): \Illuminate\Database\Eloquent\Builder
    {
        return Attendances::query()
            ->where('attendanceable_type', User::class)
            ->where('attendanceable_id', $staff->id);
    }
}
