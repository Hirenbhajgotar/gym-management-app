<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Reports\Pages;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Exports\StaffAttendanceReportExport;
use App\Filament\Admin\Clusters\Reports\Pages\StaffAttendanceReports;
use App\Models\Gym;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffAttendanceReportsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function staff_report_counts_absent_days_excluding_sundays(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);
        $this->actingAs($owner);
        Filament::setTenant($gym);

        $staff = User::factory()->create(['name' => 'Report Trainer']);
        $staff->gyms()->attach($gym->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);

        foreach (['2026-11-23', '2026-11-25'] as $date) {
            $staff->attendances()->create([
                'gym_id' => $gym->id,
                'check_in_time' => $date . ' 09:00:00',
                'check_out_time' => $date . ' 17:00:00',
                'status' => AttendanceStatus::Completed,
                'check_in_result' => 'granted',
                'session_date' => $date,
            ]);
        }

        $page = new StaffAttendanceReports();
        $page->manualGymId = $gym->id;
        $page->filters = [
            'from' => '2026-11-23',
            'to' => '2026-11-29',
            'role' => DefaultRole::TRAINER->value,
        ];

        $stats = $page->getSummaryStats();

        $this->assertCount(1, $stats['rows']);
        $this->assertSame('Report Trainer', $stats['rows'][0]['name']);
        $this->assertSame(4, $stats['rows'][0]['absent_days'], 'Six non-Sunday days in range, two with sessions => four absent days.');
    }

    #[Test]
    public function staff_csv_export_includes_absent_days(): void
    {
        $gym = Gym::factory()->create();

        $exporter = new StaffAttendanceReportExport($gym, [], null);

        $this->assertContains('Absent Days', $exporter->headings());
    }

    #[Test]
    public function staff_report_defaults_date_filters_to_the_current_month(): void
    {
        $this->travelTo('2026-11-02 10:00:00');

        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);
        $this->actingAs($owner);
        Filament::setTenant($gym);

        Livewire::test(StaffAttendanceReports::class)
            ->assertSet('filters.from', '2026-11-01')
            ->assertSet('filters.to', '2026-11-02');
    }

    #[Test]
    public function staff_report_defaults_role_filter_to_trainer(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);
        $this->actingAs($owner);
        Filament::setTenant($gym);

        Livewire::test(StaffAttendanceReports::class)
            ->assertSet('filters.role', DefaultRole::TRAINER->value);
    }

    #[Test]
    public function staff_report_page_exposes_a_pdf_export_action(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        $ownerRole->givePermissionTo(\App\Models\Permission::query()->firstOrCreate([
            'name' => 'page_staff_attendance_reports',
            'guard_name' => 'web',
        ]));
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);
        $this->actingAs($owner);
        Filament::setTenant($gym);

        Livewire::test(StaffAttendanceReports::class)
            ->assertSuccessful()
            ->assertActionVisible('export_staff_report_pdf');
    }
}
