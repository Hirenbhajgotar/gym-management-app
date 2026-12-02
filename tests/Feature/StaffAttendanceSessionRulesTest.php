<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Biometrics\DTOs\AttendanceCheckInData;
use App\Biometrics\Services\AttendanceCheckInCreator;
use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Models\Attendances;
use App\Models\BiometricDevice;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Creator-seam contract for ticket #386: staff session rules — break punches,
 * replay protection, ignored stray punches, cross-midnight ownership and the
 * twelve-hour safety guard.
 *
 * Every assertion reads observable attendance rows and receipt outcomes. No
 * test reaches into creator internals, locks or cache keys.
 */
class StaffAttendanceSessionRulesTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_a_break_punch_is_recorded_against_the_open_session_without_closing_it(): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $checkIn = now()->subHours(3)->setSeconds(0);

        $opened = $creator->create($this->punch($staff, $gym, $device, $checkIn, 0));
        $break = $creator->create($this->punch($staff, $gym, $device, $checkIn->copy()->addHour(), 2));
        $checkOut = $creator->create($this->punch($staff, $gym, $device, $checkIn->copy()->addHours(3), 1));

        $this->assertSame('created', $opened->outcome);
        $this->assertSame('break_recorded', $break->outcome);
        $this->assertSame('closed', $checkOut->outcome);

        /** @var Attendances $session */
        $session = $checkOut->attendance;
        $this->assertSame($opened->attendance?->id, $session->id);
        $this->assertSame(AttendanceStatus::Completed, $session->status);
        $this->assertCount(1, $session->break_punches);
        $this->assertSame(2, $session->break_punches[0]['status']);
        $this->assertSame(
            $checkIn->copy()->addHour()->toDateTimeString(),
            Carbon::parse($session->break_punches[0]['at'])->toDateTimeString()
        );
        // A break punch records time on site, not worked hours: duration is the
        // whole session interval and is never extended by a break marker.
        $this->assertEquals(180, $session->duration_in_minutes);
        $this->assertSame(1, $this->staffSessions($staff)->count());
        $this->assertFalse($session->needs_review);
    }

    /**
     * Every ADMS break status (2-5) is recorded on the open session; a repeated
     * same-status punch from the same device inside the replay window is ignored.
     *
     * @return array<string, array{status: int, outcome: string, breaks: int}>
     */
    public static function breakStatusProvider(): array
    {
        return [
            'break-out' => ['status' => 2, 'outcome' => 'break_recorded', 'breaks' => 1],
            'break-in' => ['status' => 3, 'outcome' => 'break_recorded', 'breaks' => 1],
            'overtime-in' => ['status' => 4, 'outcome' => 'break_recorded', 'breaks' => 1],
            'overtime-out' => ['status' => 5, 'outcome' => 'break_recorded', 'breaks' => 1],
        ];
    }

    #[DataProvider('breakStatusProvider')]
    public function test_break_statuses_are_recorded_and_replayed_breaks_are_ignored(int $status, string $outcome, int $breaks): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $checkIn = now()->subHours(2)->setSeconds(0);

        $opened = $creator->create($this->punch($staff, $gym, $device, $checkIn, 0));
        $firstBreak = $creator->create($this->punch($staff, $gym, $device, $checkIn->copy()->addMinutes(30), $status));
        $replayedBreak = $creator->create($this->punch($staff, $gym, $device, $checkIn->copy()->addMinutes(30)->addSeconds(10), $status));

        $this->assertSame('created', $opened->outcome);
        $this->assertSame($outcome, $firstBreak->outcome);
        $this->assertSame('ignored', $replayedBreak->outcome);
        $this->assertSame('replayed_punch', $replayedBreak->reason);

        /** @var Attendances $session */
        $session = $this->staffSessions($staff)->firstOrFail();
        $this->assertCount($breaks, $session->break_punches);
        $this->assertNull($session->check_out_time);
        $this->assertSame(1, $this->staffSessions($staff)->count());
    }

    /**
     * @return array<string, array{seconds: int, sameDevice: bool, status: int, ignored: bool}>
     */
    public static function replayProvider(): array
    {
        return [
            'same status same device inside window' => ['seconds' => 10, 'sameDevice' => true, 'status' => 0, 'ignored' => true],
            'same status same device at the boundary' => ['seconds' => 30, 'sameDevice' => true, 'status' => 0, 'ignored' => true],
            'same status same device outside window' => ['seconds' => 31, 'sameDevice' => true, 'status' => 0, 'ignored' => false],
            'different status inside window' => ['seconds' => 10, 'sameDevice' => true, 'status' => 1, 'ignored' => false],
            'different device inside window' => ['seconds' => 10, 'sameDevice' => false, 'status' => 0, 'ignored' => false],
        ];
    }

    #[DataProvider('replayProvider')]
    public function test_only_a_same_status_same_device_punch_inside_thirty_seconds_is_a_replay(int $seconds, bool $sameDevice, int $status, bool $ignored): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $otherDevice = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $first = now()->subMinutes(5)->setSeconds(0);

        $opened = $creator->create($this->punch($staff, $gym, $device, $first, 0));
        $second = $creator->create($this->punch(
            $staff, $gym, $device, $first->copy()->addSeconds($seconds), $status,
            $sameDevice ? null : $otherDevice
        ));

        $this->assertSame('created', $opened->outcome);
        $this->assertSame($ignored ? 'ignored' : 'closed', $second->outcome);
        if ($ignored) {
            $this->assertSame('replayed_punch', $second->reason);
        }
        $this->assertSame(1, $this->staffSessions($staff)->count());
        $checkOutTime = $this->staffSessions($staff)->firstOrFail()->check_out_time;
        if ($ignored) {
            $this->assertNull($checkOutTime);
        } else {
            $this->assertSame($first->copy()->addSeconds($seconds)->toDateTimeString(), $checkOutTime?->toDateTimeString());
        }
    }

    /**
     * @return array<string, array{status: int}>
     */
    public static function strayPunchProvider(): array
    {
        return [
            'explicit checkout' => ['status' => 1],
            'break-out' => ['status' => 2],
            'break-in' => ['status' => 3],
            'overtime-in' => ['status' => 4],
            'overtime-out' => ['status' => 5],
        ];
    }

    #[DataProvider('strayPunchProvider')]
    public function test_explicit_checkout_or_break_without_an_open_session_is_ignored(int $status): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);

        $result = (new AttendanceCheckInCreator())->create(
            $this->punch($staff, $gym, $device, now()->setSeconds(0), $status)
        );

        $this->assertSame('ignored', $result->outcome);
        $this->assertSame('no_open_staff_session', $result->reason);
        $this->assertNull($result->attendance);
        $this->assertSame(0, $this->staffSessions($staff)->count());
    }

    /**
     * @return array<string, array{checkIn: string, checkOut: string, expectedDate: string, otherDate: string, minutes: int}>
     */
    public static function midnightProvider(): array
    {
        return [
            'session crossing midnight' => [
                'checkIn' => '2026-11-27 23:30:00', 'checkOut' => '2026-11-28 01:30:00',
                'expectedDate' => '2026-11-27', 'otherDate' => '2026-11-28', 'minutes' => 120,
            ],
            'session wholly before midnight' => [
                'checkIn' => '2026-11-27 21:00:00', 'checkOut' => '2026-11-27 23:30:00',
                'expectedDate' => '2026-11-27', 'otherDate' => '2026-11-28', 'minutes' => 150,
            ],
            'session opening after midnight' => [
                'checkIn' => '2026-11-28 00:30:00', 'checkOut' => '2026-11-28 02:30:00',
                'expectedDate' => '2026-11-28', 'otherDate' => '2026-11-29', 'minutes' => 120,
            ],
        ];
    }

    #[DataProvider('midnightProvider')]
    public function test_a_session_belongs_to_the_check_in_date_without_a_split(
        string $checkIn,
        string $checkOut,
        string $expectedDate,
        string $otherDate,
        int $minutes
    ): void {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $opening = Carbon::parse($checkIn);

        $creator->create($this->punch($staff, $gym, $device, $opening, 0));
        $closed = $creator->create($this->punch($staff, $gym, $device, Carbon::parse($checkOut), 1));

        $session = $closed->attendance;
        $this->assertNotNull($session);
        $this->assertSame($expectedDate, $session->session_date->toDateString());
        $this->assertSame($expectedDate, $session->check_in_time->toDateString());
        $this->assertSame(Carbon::parse($checkOut)->toDateTimeString(), $session->check_out_time?->toDateTimeString());
        $this->assertEquals($minutes, $session->duration_in_minutes);
        $this->assertSame(1, $this->staffSessions($staff)
            ->whereDate('session_date', $expectedDate)
            ->count());
        $this->assertSame(0, $this->staffSessions($staff)
            ->whereDate('session_date', $otherDate)
            ->count());
    }

    /**
     * @return array<string, array{hours: int, status: int, flagged: bool, openRows: int, outcome: string}>
     */
    public static function safetyGuardProvider(): array
    {
        return [
            'guard opens a new session after thirteen hours' => ['hours' => 13, 'status' => 0, 'flagged' => true, 'openRows' => 1, 'outcome' => 'created'],
            'guard closes a stale session on break punch' => ['hours' => 13, 'status' => 2, 'flagged' => true, 'openRows' => 0, 'outcome' => 'ignored'],
            'guard closes a stale session on checkout punch' => ['hours' => 13, 'status' => 1, 'flagged' => true, 'openRows' => 0, 'outcome' => 'ignored'],
            'session under twelve hours is not flagged' => ['hours' => 11, 'status' => 1, 'flagged' => false, 'openRows' => 0, 'outcome' => 'closed'],
        ];
    }

    #[DataProvider('safetyGuardProvider')]
    public function test_the_twelve_hour_guard_closes_and_flags_a_stale_session_but_keeps_its_hours(int $hours, int $status, bool $flagged, int $openRows, string $outcome): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $checkIn = now()->subHours($hours)->setSeconds(0);

        $creator->create($this->punch($staff, $gym, $device, $checkIn, 0));
        $next = $creator->create($this->punch($staff, $gym, $device, $checkIn->copy()->addHours($hours), $status));

        $sessions = $this->staffSessions($staff)->orderBy('check_in_time')->get();
        $first = $sessions->firstOrFail();
        $this->assertSame(AttendanceStatus::Completed, $first->status);
        $this->assertNotNull($first->check_out_time);
        $this->assertSame($flagged, $first->needs_review);
        $this->assertEquals($hours * 60, $first->duration_in_minutes);
        $this->assertSame($openRows, $sessions->whereNull('check_out_time')->count());
        $this->assertSame($outcome, $next->outcome);
        if ($flagged) {
            $this->assertStringContainsString('twelve-hour safety guard', (string) $first->note);
        }
    }

    public function test_the_scheduled_guard_flags_a_staff_session_and_leaves_member_rows_unflagged(): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $checkIn = now()->subHours(13)->setSeconds(0);

        $staffSession = $creator->create($this->punch($staff, $gym, $device, $checkIn, 0))->attendance;
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $memberRow = $creator->create(new AttendanceCheckInData(
            subject: $member, gymId: $gym->id, device: $device, punchTime: $checkIn,
        ))->attendance;

        $this->assertSame(2, AttendanceService::autoCheckOut($gym->id));

        $staffSession?->refresh();
        $this->assertNotNull($staffSession);
        $this->assertTrue($staffSession->needs_review);
        $this->assertSame($checkIn->copy()->addHours(12)->toDateTimeString(), $staffSession->check_out_time?->toDateTimeString());
        $this->assertEquals(720, $staffSession->duration_in_minutes);

        $memberRow?->refresh();
        $this->assertNotNull($memberRow);
        $this->assertFalse($memberRow->needs_review);
    }

    /**
     * @return array<string, array{punches: array<int, array{status: int, offset: int, device: int}>, outcomes: array<int, string>, rows: int, breaks: int}>
     */
    public static function sequenceProvider(): array
    {
        return [
            'check in, break, check out' => [
                'punches' => [
                    ['status' => 0, 'offset' => 0, 'device' => 1],
                    ['status' => 2, 'offset' => 60, 'device' => 1],
                    ['status' => 1, 'offset' => 180, 'device' => 1],
                ],
                'outcomes' => ['created', 'break_recorded', 'closed'],
                'rows' => 1,
                'breaks' => 1,
            ],
            'split shift with a replayed normal punch' => [
                'punches' => [
                    ['status' => 0, 'offset' => 0, 'device' => 1],
                    ['status' => 1, 'offset' => 180, 'device' => 1],
                    ['status' => 0, 'offset' => 300, 'device' => 1],
                    ['status' => 0, 'offset' => 300, 'device' => 1],
                    ['status' => 1, 'offset' => 480, 'device' => 1],
                ],
                'outcomes' => ['created', 'closed', 'created', 'ignored', 'closed'],
                'rows' => 2,
                'breaks' => 0,
            ],
            'normal punches alternate close and open' => [
                'punches' => [
                    ['status' => 255, 'offset' => 0, 'device' => 1],
                    ['status' => 255, 'offset' => 120, 'device' => 2],
                    ['status' => 255, 'offset' => 240, 'device' => 1],
                ],
                'outcomes' => ['created', 'closed', 'created'],
                'rows' => 2,
                'breaks' => 0,
            ],
        ];
    }

    #[DataProvider('sequenceProvider')]
    public function test_punch_sequences_produce_the_expected_sessions(array $punches, array $outcomes, int $rows, int $breaks): void
    {
        $gym = Gym::factory()->create();
        $staff = $this->staffMember($gym);
        $device = $this->device($gym);
        $otherDevice = $this->device($gym);
        $creator = new AttendanceCheckInCreator();
        $start = now()->subHours(8)->setSeconds(0);
        $actual = [];

        foreach ($punches as $punch) {
            $result = $creator->create($this->punch(
                $staff, $gym, $device,
                $start->copy()->addMinutes($punch['offset']),
                $punch['status'],
                $punch['device'] === 1 ? null : $otherDevice
            ));
            $actual[] = $result->outcome;
        }

        $this->assertSame($outcomes, $actual);
        $this->assertSame($rows, $this->staffSessions($staff)->count());
        $this->assertSame($breaks, $this->staffSessions($staff)->get()->sum(function (Attendances $session): int {
            return is_array($session->break_punches) ? count($session->break_punches) : 0;
        }));
    }

    public function test_scheduled_auto_checkout_leaves_member_and_trainer_notes_untouched(): void
    {
        $gym = Gym::factory()->create();
        $checkIn = now()->subHours(13)->setSeconds(0);

        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $memberRow = $member->attendances()->create([
            'gym_id' => $gym->id,
            'check_in_time' => $checkIn,
            'note' => 'Existing member note',
            'check_in_result' => 'granted',
        ]);

        $trainer = Trainer::factory()->create(['gym_id' => $gym->id]);
        $trainerRow = $trainer->attendances()->create([
            'gym_id' => $gym->id,
            'check_in_time' => $checkIn,
            'note' => 'Existing trainer note',
            'check_in_result' => 'granted',
        ]);

        $this->assertSame(2, AttendanceService::autoCheckOut($gym->id));

        $memberRow->refresh();
        $trainerRow->refresh();

        // The note fix belongs to staff sessions only: member and trainer rows
        // must keep exactly their prior payload (no auto-checkout note written).
        $this->assertSame('Existing member note', $memberRow->note);
        $this->assertSame('Existing trainer note', $trainerRow->note);
    }

    private function staffMember(Gym $gym): User
    {
        $staff = User::factory()->create();
        $gym->users()->attach($staff, ['role' => DefaultRole::MANAGER->value]);

        return $staff;
    }

    private function device(Gym $gym): BiometricDevice
    {
        return BiometricDevice::factory()->deviceNative()->create(['gym_id' => $gym->id]);
    }

    private function punch(
        User $staff,
        Gym $gym,
        BiometricDevice $device,
        Carbon $punchTime,
        int $punchStatus,
        ?BiometricDevice $fromDevice = null
    ): AttendanceCheckInData {
        return new AttendanceCheckInData(
            subject: $staff,
            gymId: $gym->id,
            device: $fromDevice ?? $device,
            punchTime: $punchTime,
            punchStatus: $punchStatus,
            isCheckOut: $punchStatus === 1,
        );
    }

    private function staffSessions(User $staff): Builder
    {
        return Attendances::query()
            ->where('attendanceable_type', User::class)
            ->where('attendanceable_id', $staff->id);
    }
}
