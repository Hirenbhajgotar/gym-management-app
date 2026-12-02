<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Attendances;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\StaffAttendanceSummary;
use App\Models\Trainer;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffAttendanceIdentityTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function a_roster_linked_trainer_punch_is_visible_on_the_staff_attendance_list(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $actor = User::factory()->create(['email_verified_at' => now()]);
        $actor->gyms()->attach($gym->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);
        $managerRole = SpatieRole::query()->firstOrCreate([
            'name' => DefaultRole::MANAGER->value,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);
        $actor->assignRole($managerRole);
        $permission = Permission::query()->firstOrCreate(['name' => 'view_any_staff_attendance', 'guard_name' => 'web']);
        $managerRole->givePermissionTo($permission);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $trainer = User::factory()->create(['name' => 'Roster Trainer']);
        Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $trainer->id]);

        $trainer->attendances()->create([
            'gym_id' => $gym->id,
            'check_in_time' => now()->subHours(2),
            'check_out_time' => now()->subHour(),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            'session_date' => now()->toDateString(),
        ]);

        $this->assertDatabaseHas('attendances', [
            'gym_id' => $gym->id,
            'attendanceable_type' => User::class,
            'attendanceable_id' => $trainer->id,
        ]);

        $this->actingAs($actor);
        Filament::setTenant($gym);

        Livewire::test(ListStaffAttendances::class)
            ->assertCanSeeTableRecords([StaffAttendanceSummary::findOrFail($trainer->id)]);
    }

    #[Test]
    public function staff_attendance_list_exposes_a_pdf_export_action(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $actor = User::factory()->create(['email_verified_at' => now()]);
        $actor->gyms()->attach($gym->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);
        $managerRole = SpatieRole::query()->firstOrCreate([
            'name' => DefaultRole::MANAGER->value,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);
        $actor->assignRole($managerRole);
        foreach (['view_any_staff_attendance', 'export_staff_attendance'] as $name) {
            $managerRole->givePermissionTo(Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($actor);
        Filament::setTenant($gym);

        Livewire::test(ListStaffAttendances::class)
            ->assertActionVisible('export_staff_attendance_pdf');
    }

    #[Test]
    public function staff_pdf_report_view_renders_the_expected_columns(): void
    {
        $gym = Gym::factory()->create();

        $html = view('pdf.staff-attendance-report', [
            'gym' => $gym,
            'rows' => collect([[
                'name' => 'Report Staff',
                'role' => 'trainer',
                'days_present' => 2,
                'absent_days' => 1,
                'worked_hours' => 7.5,
                'average_hours_per_session' => 3.75,
                'session_count' => 2,
                'break_count' => 1,
            ]]),
            'filters' => [],
        ])->render();

        $this->assertStringContainsString('Report Staff', $html);
        $this->assertStringContainsString('Worked hours', $html);
        $this->assertStringContainsString('Absent days', $html);
        $this->assertStringContainsString('7.50', $html);
    }

    #[Test]
    public function default_today_tab_uses_session_date_not_created_at(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $actor = User::factory()->create(['email_verified_at' => now()]);
        $actor->gyms()->attach($gym->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);
        $managerRole = SpatieRole::query()->firstOrCreate([
            'name' => DefaultRole::MANAGER->value,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);
        $actor->assignRole($managerRole);
        $permission = Permission::query()->firstOrCreate(['name' => 'view_any_staff_attendance', 'guard_name' => 'web']);
        $managerRole->givePermissionTo($permission);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $staff = User::factory()->create(['name' => 'Backdated Staff']);
        $staff->gyms()->attach($gym->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $yesterday = now()->subDay();

        $staff->attendances()->create([
            'gym_id' => $gym->id,
            'check_in_time' => $yesterday,
            'check_out_time' => $yesterday->copy()->addHour(),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            'session_date' => $yesterday->toDateString(),
        ]);

        $summary = StaffAttendanceSummary::findOrFail($staff->id);

        $this->actingAs($actor);
        Filament::setTenant($gym);

        Livewire::test(ListStaffAttendances::class)
            ->assertCanNotSeeTableRecords([$summary])
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$summary]);
    }
}
