<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\StaffAttendanceSummary;
use App\Models\Trainer;
use App\Models\User;
use App\Services\StaffAttendanceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffAttendanceSummaryTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private StaffAttendanceService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-28 12:00:00');
        $this->gym = Gym::factory()->create();
        $this->service = resolve(StaffAttendanceService::class);
    }

    public function test_historical_trainer_attendance_is_included_after_the_contract_remap(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER);
        $trainerUser = $this->staff(DefaultRole::TRAINER, ['name' => 'Mapped Trainer']);

        $trainer = Trainer::factory()->create([
            'gym_id' => $this->gym->id,
            'user_id' => $trainerUser->id,
        ]);

        $this->attendance($trainer, '2026-11-28 09:00:00', '2026-11-28 13:00:00', [
            'break_punches' => [
                ['status' => 2, 'at' => '2026-11-28T10:00:00+00:00', 'device_id' => 1],
                ['status' => 3, 'at' => '2026-11-28T11:00:00+00:00', 'device_id' => 1],
            ],
        ]);
        $this->attendance($trainerUser, '2026-11-28 14:00:00', '2026-11-28 15:00:00', [
            'session_date' => '2026-11-28',
        ]);

        $rows = $this->service->summaries($this->gym)->keyBy('user_id');

        $this->assertSame(2, $rows[$trainerUser->id]['session_count']);
        $this->assertSame(5.0, $rows[$trainerUser->id]['worked_hours']);
        $this->assertSame(2.5, $rows[$trainerUser->id]['average_hours_per_session']);
        $this->assertSame(2, $rows[$trainerUser->id]['break_count']);
        $this->assertSame(1, $rows[$trainerUser->id]['days_present']);
        $this->assertSame(DefaultRole::TRAINER->value, $rows[$trainerUser->id]['role']);

        $this->assertSame(0, $rows[$manager->id]['session_count']);
        $this->assertSame(0.0, $rows[$manager->id]['worked_hours']);
    }

    public function test_open_session_is_tentative_and_does_not_make_a_present_day(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER);

        $this->attendance($manager, '2026-11-28 10:00:00', null, [
            'session_date' => '2026-11-28',
        ]);

        $row = $this->service->summaries($this->gym)->firstWhere('user_id', $manager->id);

        $this->assertSame(1, $row['session_count']);
        $this->assertSame(2.0, $row['worked_hours']);
        $this->assertSame(0, $row['days_present']);
    }

    public function test_owners_admins_and_other_tenants_are_excluded_and_a_person_is_counted_once(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER, ['name' => 'Dual Role']);
        $manager->assignRole($this->role(DefaultRole::TRAINER));

        $owner = $this->staff(DefaultRole::GYM_OWNER);
        $otherGym = Gym::factory()->create();
        $foreign = User::factory()->create();
        $foreign->gyms()->attach($otherGym->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);

        foreach ([$manager, $owner, $foreign] as $subject) {
            $this->attendance($subject, '2026-11-28 09:00:00', '2026-11-28 10:00:00', [
                'gym_id' => $subject->is($foreign) ? $otherGym->id : $this->gym->id,
                'session_date' => '2026-11-28',
            ]);
        }

        $rows = $this->service->summaries($this->gym);

        $this->assertCount(1, $rows);
        $this->assertSame($manager->id, $rows->first()['user_id']);
        $this->assertSame(DefaultRole::MANAGER->value, $rows->first()['role']);
        $this->assertSame(1, $rows->first()['session_count']);
    }

    public function test_summaries_are_filtered_by_staff_member_role_and_date_range(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER);
        $receptionist = $this->staff(DefaultRole::RECEPTIONIST);

        $this->attendance($manager, '2026-11-27 09:00:00', '2026-11-27 11:00:00', [
            'session_date' => '2026-11-27',
        ]);
        $this->attendance($manager, '2026-11-28 09:00:00', '2026-11-28 10:00:00', [
            'session_date' => '2026-11-28',
        ]);
        $this->attendance($receptionist, '2026-11-28 09:00:00', '2026-11-28 10:00:00', [
            'session_date' => '2026-11-28',
        ]);

        $this->assertSame(
            [$manager->id],
            $this->service->summaries($this->gym, staffUserId: $manager->id)->pluck('user_id')->all()
        );
        $this->assertSame(
            [$receptionist->id],
            $this->service->summaries($this->gym, role: DefaultRole::RECEPTIONIST->value)->pluck('user_id')->all()
        );

        $filtered = $this->service->summaries(
            $this->gym,
            from: Carbon::parse('2026-11-28 00:00:00'),
            to: Carbon::parse('2026-11-28 23:59:59')
        );

        $this->assertSame(1, $filtered->firstWhere('user_id', $manager->id)['session_count']);
        $this->assertSame(1.0, $filtered->firstWhere('user_id', $manager->id)['worked_hours']);
    }

    public function test_sql_backed_summary_applies_the_date_filter_to_present_days_too(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER);

        $this->attendance($manager, '2026-11-27 09:00:00', '2026-11-27 14:00:00', [
            'session_date' => '2026-11-27',
        ]);
        $this->attendance($manager, '2026-11-28 09:00:00', '2026-11-28 14:00:00', [
            'session_date' => '2026-11-28',
        ]);

        $row = fn (?Carbon $from, ?Carbon $to): StaffAttendanceSummary => $this->service
            ->scopeSummaryQuery(StaffAttendanceSummary::query(), $this->gym, null, $from, $to)
            ->where('users.id', $manager->id)
            ->firstOrFail();

        $all = $row(null, null);
        $filtered = $row(Carbon::parse('2026-11-28 00:00:00'), Carbon::parse('2026-11-28 23:59:59'));

        // Both qualifying dates count without a filter, but the table must not
        // keep counting the out-of-range date once the same filter is applied to
        // hours, sessions and breaks.
        $this->assertSame(2, (int) $all->days_present);
        $this->assertSame(1, (int) $filtered->days_present);
        $this->assertSame(5.0, (float) $filtered->worked_hours);
        $this->assertSame(1, (int) $filtered->session_count);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function staff(DefaultRole $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->gyms()->attach($this->gym->id, ['role' => $role->value, 'active' => true]);

        return $user;
    }

    private function role(DefaultRole $role): \Spatie\Permission\Models\Role
    {
        return \Spatie\Permission\Models\Role::query()->firstOrCreate([
            'name' => $role->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function attendance(
        Attendances|Trainer|User $subject,
        string $checkIn,
        ?string $checkOut,
        array $extra = []
    ): Attendances {
        $attributes = array_merge([
            'gym_id' => $this->gym->id,
            'check_in_time' => Date::parse($checkIn),
            'check_out_time' => $checkOut === null ? null : Date::parse($checkOut),
            'status' => $checkOut === null ? AttendanceStatus::Present : AttendanceStatus::Completed,
            'check_in_result' => 'granted',
        ], $extra);

        $attendance = $subject->attendances()->create($attributes);

        if ($subject instanceof Trainer) {
            $this->remapHistoricalTrainerAttendance();
        }

        return $attendance;
    }

    private function remapHistoricalTrainerAttendance(): void
    {
        $migration = require database_path(
            'migrations/2026_11_29_100000_remap_historical_trainer_attendance_to_users.php'
        );
        $migration->up();
    }
}
