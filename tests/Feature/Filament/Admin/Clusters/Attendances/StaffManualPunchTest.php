<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Attendances;

use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\StaffAttendanceSummary;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Manual Filament punches for staff must use the same creator as terminal
 * ingress, so a correction cannot bypass session, replay or worked-hour rules.
 */
final class StaffManualPunchTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-28 12:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->gym = Gym::factory()->create();
        setPermissionsTeamId($this->gym->id);

        $this->manager = $this->actingStaff(DefaultRole::MANAGER, [
            'view_any_attendance',
            'view_any_staff_attendance',
            'create_staff_attendance',
        ]);

        Filament::setTenant($this->gym);
    }

    public function test_a_manager_can_record_a_manual_check_in_for_a_staff_member(): void
    {
        $staff = $this->staff(DefaultRole::RECEPTIONIST, 'Manual Receptionist');
        $summary = StaffAttendanceSummary::findOrFail($staff->id);

        Livewire::test(ListStaffAttendances::class)
            ->set('activeTab', 'all')
            ->callTableAction('record_check_in', $summary, data: [
                'punch_time' => '2026-11-28 09:00',
            ]);

        $session = $this->sessions($staff)->firstOrFail();
        $this->assertSame(User::class, $session->attendanceable_type);
        $this->assertSame($staff->id, $session->attendanceable_id);
        $this->assertSame('09:00:00', $session->check_in_time->format('H:i:s'));
        $this->assertSame('2026-11-28', $session->session_date->toDateString());
        $this->assertSame('manual', $session->check_in_method);
        $this->assertSame('manual', $session->provider_type);
        $this->assertNull($session->device_id);
        $this->assertNull($session->check_out_time);
    }

    public function test_a_manager_can_record_a_manual_break_and_checkout_against_the_open_session(): void
    {
        $staff = $this->staff(DefaultRole::TRAINER, 'Manual Trainer');
        $summary = StaffAttendanceSummary::findOrFail($staff->id);

        Livewire::test(ListStaffAttendances::class)
            ->set('activeTab', 'all')
            ->callTableAction('record_check_in', $summary, data: ['punch_time' => '2026-11-28 09:00'])
            ->callTableAction('record_break', $summary, data: ['punch_time' => '2026-11-28 12:00'])
            ->callTableAction('record_check_out', $summary, data: ['punch_time' => '2026-11-28 17:00']);

        $sessions = $this->sessions($staff);
        $this->assertCount(1, $sessions);

        $session = $sessions->first();
        $this->assertSame('17:00:00', $session->check_out_time->format('H:i:s'));
        $this->assertCount(1, $session->break_punches);
        $this->assertSame(2, $session->break_punches[0]['status']);
        $this->assertNull($session->break_punches[0]['device_id']);
    }

    public function test_a_manual_checkout_without_an_open_session_is_ignored(): void
    {
        $staff = $this->staff(DefaultRole::MANAGER, 'Lone Manager');

        Livewire::test(ListStaffAttendances::class)
            ->set('activeTab', 'all')
            ->callTableAction('record_check_out', StaffAttendanceSummary::findOrFail($staff->id), data: [
                'punch_time' => '2026-11-28 10:00',
            ]);

        $this->assertCount(0, $this->sessions($staff));
    }

    private function actingStaff(DefaultRole $role, array $permissions): User
    {
        $user = User::factory()->create();
        $user->gyms()->attach($this->gym->id, ['role' => $role->value, 'active' => true]);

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
        $this->actingAs($user);

        return $user;
    }

    private function staff(DefaultRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->gyms()->attach($this->gym->id, ['role' => $role->value, 'active' => true]);

        return $user;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Attendances>
     */
    private function sessions(User $staff): \Illuminate\Database\Eloquent\Collection
    {
        return Attendances::query()
            ->where('attendanceable_type', User::class)
            ->where('attendanceable_id', $staff->id)
            ->orderBy('check_in_time')
            ->get();
    }
}
