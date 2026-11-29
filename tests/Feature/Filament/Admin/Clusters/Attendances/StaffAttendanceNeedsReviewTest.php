<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Attendances;

use App\Enums\AttendanceStatus;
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

final class StaffAttendanceNeedsReviewTest extends TestCase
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

    public function test_a_manager_can_find_and_review_sessions_flagged_by_the_safety_guard(): void
    {
        $manager = User::factory()->create();
        $manager->gyms()->attach($this->gym->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);
        setPermissionsTeamId($this->gym->id);
        $role = SpatieRole::query()->firstOrCreate([
            'name' => DefaultRole::MANAGER->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
        $manager->assignRole($role);
        foreach (['view_any_staff_attendance', 'update_staff_attendance'] as $permissionName) {
            $role->givePermissionTo(Permission::query()->firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]));
        }
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($manager);
        Filament::setTenant($this->gym);

        $flagged = $this->staff('Flagged Session');
        $clean = $this->staff('Clean Session');
        $flaggedSession = $this->createSession($flagged, true);
        $this->createSession($clean, false);

        $component = Livewire::test(ListStaffAttendances::class)->set('activeTab', 'all');
        $columns = $component->instance()->getTable()->getColumns();
        $filters = $component->instance()->getTable()->getFilters();

        $this->assertArrayHasKey('review_count', $columns);
        $this->assertArrayHasKey('needs_review', $filters);
        $this->assertSame(1, (int) $component->instance()->getTableRecords()->firstWhere('id', $flagged->id)->review_count);

        $flaggedRow = StaffAttendanceSummary::findOrFail($flagged->id);
        $cleanRow = StaffAttendanceSummary::findOrFail($clean->id);

        $component->filterTable('needs_review', true)
            ->assertCanSeeTableRecords([$flaggedRow])
            ->assertCanNotSeeTableRecords([$cleanRow]);

        $component->callTableAction('mark_reviewed', $flaggedRow);

        $flaggedSession->refresh();
        $this->assertFalse($flaggedSession->needs_review);
        $this->assertStringContainsString('Reviewed by', (string) $flaggedSession->note);
    }

    private function staff(string $name): User
    {
        $staff = User::factory()->create(['name' => $name]);
        $staff->gyms()->attach($this->gym->id, ['role' => DefaultRole::RECEPTIONIST->value, 'active' => true]);

        return $staff;
    }

    private function createSession(User $staff, bool $needsReview): Attendances
    {
        return $staff->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => Date::parse('2026-11-28 08:00:00'),
            'check_out_time' => Date::parse('2026-11-28 21:00:00'),
            'session_date' => '2026-11-28',
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            'needs_review' => $needsReview,
        ]);
    }
}
