<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Filament\Admin\Clusters\Reports\Pages\StaffAttendanceReports;
use App\Models\Gym;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffAttendanceReportsAccessTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function an_owner_sees_the_staff_report_page_and_both_exports_without_manual_grants(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value, 'active' => true]);
        $owner->assignRole($ownerRole);

        $this->actingAs($owner);
        Filament::setTenant($gym);

        $this->assertTrue(StaffAttendanceReports::canAccess());

        Livewire::test(StaffAttendanceReports::class)
            ->assertSuccessful()
            ->assertActionVisible('export_staff_report_csv')
            ->assertActionVisible('export_staff_report_pdf');

        Livewire::test(ListStaffAttendances::class)
            ->assertSuccessful()
            ->assertActionVisible('export_staff_attendance_csv')
            ->assertActionVisible('export_staff_attendance_pdf');

        Livewire::test(ListStaffAttendances::class)
            ->callAction('export_staff_attendance_pdf')
            ->assertHasNoActionErrors();

        Livewire::test(StaffAttendanceReports::class)
            ->callAction('export_staff_report_csv')
            ->assertHasNoActionErrors()
            ->callAction('export_staff_report_pdf')
            ->assertHasNoActionErrors();
    }
}
