<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Events\Reports\AttendanceStatsUpdated;
use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Pages\ListGymMemberAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Models\AttendanceCorrection;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Permission;
use App\Models\StaffAttendanceSummary;
use App\Models\User;
use App\Services\AttendanceCorrectionService;
use App\Services\ReportCacheService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\MocksFlexibleAttendanceCache;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Manager corrections of attendance times must be traceable: a mandatory reason,
 * an immutable audit entry, and the existing after-commit observer refresh.
 */
final class AttendanceCorrectionTest extends TestCase
{
    use MocksFlexibleAttendanceCache;
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([AttendanceStatsUpdated::class]);
        Date::setTestNow('2026-11-28 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->gym = Gym::factory()->create();
        setPermissionsTeamId($this->gym->id);
    }

    public function test_a_manager_can_correct_a_staff_session_and_the_audit_entry_records_the_reason(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, ['update_staff_attendance']);
        $staff = $this->staff(DefaultRole::RECEPTIONIST, 'Corrected Receptionist');
        $attendance = $this->createAttendanceSession($staff, '2026-11-28 09:00:00', '2026-11-28 12:00:00');

        $this->actingAs($manager);

        $corrected = resolve(AttendanceCorrectionService::class)->correct($attendance, [
            'check_in_time' => '2026-11-28 08:30:00',
            'check_out_time' => '2026-11-28 17:00:00',
            'reason' => 'Terminal punch was missed; times taken from the signed badge log.',
        ], $manager);

        $this->assertSame('08:30:00', $corrected->check_in_time->format('H:i:s'));
        $this->assertSame('17:00:00', $corrected->check_out_time->format('H:i:s'));
        $this->assertSame(AttendanceStatus::Completed, $corrected->status);

        $audit = AttendanceCorrection::query()->where('attendance_id', $attendance->id)->firstOrFail();
        $this->assertSame($this->gym->id, $audit->gym_id);
        $this->assertSame($manager->id, $audit->corrected_by);
        $this->assertSame('Terminal punch was missed; times taken from the signed badge log.', $audit->reason);
        $this->assertSame('09:00:00', $audit->previous_check_in_time->format('H:i:s'));
        $this->assertSame('12:00:00', $audit->previous_check_out_time->format('H:i:s'));
        $this->assertSame('08:30:00', $audit->new_check_in_time->format('H:i:s'));
        $this->assertSame('17:00:00', $audit->new_check_out_time->format('H:i:s'));
    }

    public function test_the_audit_entry_cannot_be_changed_or_deleted(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, ['update_staff_attendance']);
        $staff = $this->staff(DefaultRole::TRAINER, 'Audited Trainer');
        $attendance = $this->createAttendanceSession($staff, '2026-11-28 09:00:00', '2026-11-28 13:00:00');

        resolve(AttendanceCorrectionService::class)->correct($attendance, [
            'check_in_time' => '2026-11-28 09:15:00',
            'reason' => 'Punch recorded fifteen minutes late.',
        ], $manager);

        $audit = AttendanceCorrection::query()->firstOrFail();

        try {
            $audit->update(['reason' => 'rewritten']);
            $this->fail('A correction audit entry must not be editable.');
        } catch (LogicException) {
            $this->assertSame('Punch recorded fifteen minutes late.', $audit->fresh()->reason);
        }

        try {
            $audit->delete();
            $this->fail('A correction audit entry must not be deletable.');
        } catch (LogicException) {
            $this->assertSame(1, AttendanceCorrection::query()->count());
        }
    }

    public function test_a_reason_is_mandatory_for_a_correction(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, ['update_staff_attendance']);
        $staff = $this->staff(DefaultRole::MANAGER, 'No Reason Manager');
        $attendance = $this->createAttendanceSession($staff, '2026-11-28 09:00:00', '2026-11-28 13:00:00');

        try {
            resolve(AttendanceCorrectionService::class)->correct($attendance, [
                'check_in_time' => '2026-11-28 08:00:00',
                'reason' => '   ',
            ], $manager);
            $this->fail('A blank reason must be refused.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, AttendanceCorrection::query()->count());
            $this->assertSame('09:00:00', $attendance->fresh()->check_in_time->format('H:i:s'));
        }
    }

    public function test_a_correction_invalidates_caches_and_broadcasts_through_the_existing_observer(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, ['update_staff_attendance']);
        $staff = $this->staff(DefaultRole::MANAGER, 'Fresh Figures Manager');
        $attendance = $this->createAttendanceSession($staff, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        $keys = [
            ReportCacheService::getStaffAttendanceStatsCacheKey($this->gym->id),
            ReportCacheService::getAttendanceTabCountsCacheKey($this->gym->id, User::class),
            'widget:attendance_stats:gym:' . $this->gym->id . ':' . md5(User::class),
        ];
        $this->seedStaleFlexibleCache($keys);

        // Ignore the dispatch from creating the session; only the correction's
        // write-effect must be counted here.
        Event::fake([AttendanceStatsUpdated::class]);

        resolve(AttendanceCorrectionService::class)->correct($attendance, [
            'check_out_time' => '2026-11-28 14:00:00',
            'reason' => 'Check-out punch was missed at the door.',
        ], $manager);

        foreach ($keys as $key) {
            $this->assertNull(Cache::get($key), "Cached value {$key} should be invalidated by the correction");
            $this->assertNull(
                Cache::get(self::FLEXIBLE_METADATA_PREFIX . $key),
                "Flexible metadata for {$key} should be invalidated by the correction"
            );
        }

        Event::assertDispatchedTimes(AttendanceStatsUpdated::class, 1);
        Event::assertDispatched(
            AttendanceStatsUpdated::class,
            fn (AttendanceStatsUpdated $event): bool => $event->gymId === $this->gym->id
        );
    }

    public function test_managers_can_correct_attendance_but_receptionists_and_trainers_cannot(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_staff_attendance',
            'update_staff_attendance', 'update_gym_member_attendance',
        ]);
        $staff = $this->staff(DefaultRole::RECEPTIONIST, 'Permission Receptionist');
        $this->createAttendanceSession($staff, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        $this->actingAs($manager);
        Filament::setTenant($this->gym);

        $component = Livewire::test(ListStaffAttendances::class);
        $component->assertTableActionVisible('correct_session', StaffAttendanceSummary::findOrFail($staff->id));

        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $memberSession = $this->createAttendanceSession($member, '2026-11-28 09:00:00', '2026-11-28 10:00:00');
        Livewire::test(ListGymMemberAttendances::class)
            ->assertTableActionVisible('edit', $memberSession);

        foreach ([DefaultRole::RECEPTIONIST, DefaultRole::TRAINER] as $role) {
            $actor = $this->actor($role, [
                'view_any_attendance', 'view_any_staff_attendance', 'view_staff_attendance',
            ]);
            $this->actingAs($actor);
            Filament::setTenant($this->gym);

            $this->assertFalse($actor->can('update_staff_attendance'));
            $this->assertFalse($actor->can('update_gym_member_attendance'));
            Livewire::test(ListStaffAttendances::class)
                ->assertTableActionHidden('correct_session', StaffAttendanceSummary::findOrFail($staff->id));
            Livewire::test(ListGymMemberAttendances::class)
                ->assertTableActionHidden('edit', $memberSession);
        }
    }

    public function test_a_manager_can_correct_times_from_the_attendance_table_action(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_gym_member_attendance', 'update_attendance',
        ]);
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $session = $this->createAttendanceSession($member, '2026-11-28 09:00:00', '2026-11-28 13:00:00');

        $this->actingAs($manager);
        Filament::setTenant($this->gym);

        Livewire::test(ListGymMemberAttendances::class)
            ->callTableAction('edit', $session, data: [
                'check_in_time' => '2026-11-28 08:45:00',
                'check_out_time' => '2026-11-28 16:30:00',
                'reason' => 'Both punches were recorded on the wrong terminal.',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('08:45:00', $session->fresh()->check_in_time->format('H:i:s'));
        $this->assertSame('16:30:00', $session->fresh()->check_out_time->format('H:i:s'));
        $this->assertSame(
            'Both punches were recorded on the wrong terminal.',
            AttendanceCorrection::query()->firstOrFail()->reason
        );
    }

    public function test_a_manager_can_correct_a_staff_session_from_the_staff_page(): void
    {
        $manager = $this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_staff_attendance', 'update_staff_attendance',
        ]);
        $staff = $this->staff(DefaultRole::RECEPTIONIST, 'Page Receptionist');
        $session = $this->createAttendanceSession($staff, '2026-11-28 09:00:00', '2026-11-28 13:00:00');

        $this->actingAs($manager);
        Filament::setTenant($this->gym);

        Livewire::test(ListStaffAttendances::class)
            ->callTableAction('correct_session', StaffAttendanceSummary::findOrFail($staff->id), data: [
                'session_id' => $session->id,
                'check_in_time' => '2026-11-28 09:30:00',
                'check_out_time' => '2026-11-28 18:00:00',
                'reason' => 'Clocked in late and forgot to punch out.',
            ]);

        $this->assertSame('09:30:00', $session->fresh()->check_in_time->format('H:i:s'));
        $this->assertSame('18:00:00', $session->fresh()->check_out_time->format('H:i:s'));
        $audit = AttendanceCorrection::query()->firstOrFail();
        $this->assertSame($manager->id, $audit->corrected_by);
        $this->assertSame('Clocked in late and forgot to punch out.', $audit->reason);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function actor(DefaultRole $role, array $permissions, ?User $user = null): User
    {
        $user ??= User::factory()->create(['email_verified_at' => now()]);

        if (! $user->gyms()->whereKey($this->gym->id)->exists()) {
            $user->gyms()->attach($this->gym->id, ['role' => $role->value, 'active' => true]);
        }

        setPermissionsTeamId($this->gym->id);
        $roleModel = SpatieRole::query()->firstOrCreate([
            'name' => $role->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
        $user->assignRole($roleModel);

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $roleModel->givePermissionTo($permission);
        }

        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function staff(DefaultRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->gyms()->attach($this->gym->id, ['role' => $role->value, 'active' => true]);

        return $user;
    }

    private function createAttendanceSession(GymMember|User $subject, string $from, string $to): Attendances
    {
        return $subject->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => \Illuminate\Support\Facades\Date::parse($from),
            'check_out_time' => \Illuminate\Support\Facades\Date::parse($to),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            ...($subject instanceof User ? ['session_date' => \Illuminate\Support\Facades\Date::parse($from)->toDateString()] : []),
        ]);
    }
}
