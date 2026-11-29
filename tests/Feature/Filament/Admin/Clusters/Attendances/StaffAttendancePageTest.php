<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Attendances;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Widgets\StaffAttendanceStats;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\StaffAttendanceSummary;
use App\Models\Trainer;
use App\Models\User;
use App\Services\ReportCacheService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use ReflectionMethod;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffAttendancePageTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-28 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->gym = Gym::factory()->create();
        setPermissionsTeamId($this->gym->id);
    }

    public function test_staff_page_lives_in_the_attendances_cluster_beside_the_member_page(): void
    {
        $this->actingAs($this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_staff_attendance',
        ]));
        Filament::setTenant($this->gym);

        $this->assertSame(
            \App\Filament\Admin\Clusters\Attendances::class,
            StaffAttendanceResource::getCluster()
        );

        $component = Livewire::test(ListStaffAttendances::class);
        $columns = $component->instance()->getTable()->getColumns();

        foreach ([
            'days_present',
            'worked_hours',
            'average_hours_per_session',
            'session_count',
            'break_count',
        ] as $column) {
            $this->assertArrayHasKey($column, $columns);
        }

        $this->assertContains('staff_member', array_keys($component->instance()->getTable()->getFilters()));
        $this->assertContains('role', array_keys($component->instance()->getTable()->getFilters()));
    }

    public function test_historical_trainer_attendance_appears_on_the_staff_page_after_the_contract_remap(): void
    {
        $this->actingAs($this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_staff_attendance',
        ]));
        Filament::setTenant($this->gym);

        $manager = $this->staff(DefaultRole::MANAGER, 'Manager One');
        $trainerUser = $this->staff(DefaultRole::TRAINER, 'Trainer One');
        $trainer = Trainer::factory()->create([
            'gym_id' => $this->gym->id,
            'user_id' => $trainerUser->id,
        ]);

        $this->createSession($trainer, '2026-11-28 09:00:00', '2026-11-28 13:00:00');
        $this->createSession($manager, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        Livewire::test(ListStaffAttendances::class)
            ->assertCanSeeTableRecords([
                StaffAttendanceSummary::findOrFail($manager->id),
                StaffAttendanceSummary::findOrFail($trainerUser->id),
            ])
            ->filterTable('role', DefaultRole::TRAINER->value)
            ->assertCanSeeTableRecords([StaffAttendanceSummary::findOrFail($trainerUser->id)])
            ->assertCanNotSeeTableRecords([StaffAttendanceSummary::findOrFail($manager->id)]);
    }

    public function test_trainers_see_only_their_own_attendance_and_receptionists_cannot_edit(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER, 'Manager One');
        $trainerUser = $this->staff(DefaultRole::TRAINER, 'Trainer One');
        $this->createSession($manager, '2026-11-28 09:00:00', '2026-11-28 10:00:00');
        $this->createSession($trainerUser, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        $trainerActor = $this->actor(DefaultRole::TRAINER, [
            'view_any_attendance', 'view_staff_attendance',
        ], $trainerUser);
        $this->actingAs($trainerActor);
        Filament::setTenant($this->gym);

        $this->assertTrue($trainerActor->can('view_staff_attendance'));
        $this->assertTrue($trainerActor->can('view_any_attendance'));
        $this->assertTrue(\App\Filament\Admin\Clusters\Attendances::canAccess());
        $this->assertTrue(ListStaffAttendances::canAccess());
        $this->assertFalse(StaffAttendanceResource::canViewAny());
        $this->assertFalse(StaffAttendanceResource::canCreate());

        $component = Livewire::test(ListStaffAttendances::class);
        $this->assertStringNotContainsString('Forbidden', strip_tags($component->html()));
        $component
            ->assertCanSeeTableRecords([StaffAttendanceSummary::findOrFail($trainerUser->id)])
            ->assertCanNotSeeTableRecords([StaffAttendanceSummary::findOrFail($manager->id)]);

        $receptionist = $this->actor(DefaultRole::RECEPTIONIST, [
            'view_any_attendance', 'view_any_staff_attendance',
            'view_staff_attendance', 'create_staff_attendance',
        ]);
        $this->actingAs($receptionist);
        Filament::setTenant($this->gym);

        $this->assertTrue(StaffAttendanceResource::canCreate());
        $this->assertFalse($receptionist->can('update_staff_attendance'));
    }

    public function test_refresh_uses_the_private_channel_and_preserves_filters_and_pagination(): void
    {
        $this->actingAs($this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_staff_attendance',
        ]));
        Filament::setTenant($this->gym);

        $first = $this->staff(DefaultRole::MANAGER, 'Manager One');
        $second = $this->staff(DefaultRole::MANAGER, 'Manager Two');
        $third = $this->staff(DefaultRole::MANAGER, 'Manager Three');
        foreach ([$first, $second, $third] as $subject) {
            $this->createSession($subject, '2026-11-28 09:00:00', '2026-11-28 10:00:00');
        }

        $component = Livewire::test(ListStaffAttendances::class)
            ->set('activeTab', 'all')
            ->set('tableRecordsPerPage', 2)
            ->set('paginators.page', 2)
            ->assertSet('paginators.page', 2);

        $instance = $component->instance();
        $event = "echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated";
        $this->assertSame('resetAttendanceTable', $instance->getListeners()[$event] ?? null);

        $fourth = $this->staff(DefaultRole::MANAGER, 'Manager Ahead');
        $this->createSession($fourth, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        $component->call('resetAttendanceTable')
            ->assertSet('activeTab', 'all')
            ->assertSet('paginators.page', 2);

        // Expand the page after asserting the working view survived the refresh:
        // the newly created row must now be present without remounting.
        $visibleIds = $component->set('tableRecordsPerPage', 'all')
            ->instance()
            ->getTableRecords()
            ->pluck('id')
            ->all();

        $this->assertContains($fourth->id, $visibleIds);
    }

    public function test_widget_reads_its_central_key_and_refreshes_after_a_write(): void
    {
        $this->actingAs($this->actor(DefaultRole::MANAGER, [
            'view_any_attendance', 'view_any_staff_attendance', 'widget_staff_attendance_stats',
        ]));
        Filament::setTenant($this->gym);

        $subject = $this->staff(DefaultRole::MANAGER, 'Manager One');
        $key = ReportCacheService::getStaffAttendanceStatsCacheKey($this->gym->id);
        Cache::put($key, [
            'days_present' => 9,
            'worked_hours' => 99.0,
            'average_hours_per_session' => 9.0,
            'session_count' => 11,
            'break_count' => 7,
            'staff_count' => 1,
        ], now()->addMinutes(15));
        Cache::put("illuminate:cache:flexible:created:{$key}", now()->getTimestamp(), now()->addMinutes(15));

        $component = Livewire::test(StaffAttendanceStats::class);
        $listeners = (new ReflectionMethod($component->instance(), 'getListeners'))->invoke($component->instance());
        $this->assertSame(
            '$refresh',
            $listeners["echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated"] ?? null
        );
        $component->assertSeeText('99.00 h');

        $this->createSession($subject, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        $this->assertFalse(Cache::has($key));
        $component->call('$refresh')->assertSeeText('1.00 h');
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
            $permission = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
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

    private function createSession(User|Trainer $subject, string $from, string $to): Attendances
    {
        $attendance = $subject->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => Date::parse($from),
            'check_out_time' => Date::parse($to),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            ...($subject instanceof User ? ['session_date' => Date::parse($from)->toDateString()] : []),
        ]);

        if ($subject instanceof Trainer) {
            $migration = require database_path(
                'migrations/2026_11_29_100000_remap_historical_trainer_attendance_to_users.php'
            );
            $migration->up();
        }

        return $attendance;
    }
}
