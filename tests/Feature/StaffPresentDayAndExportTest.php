<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Exports\StaffAttendanceReportExport;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Filament\Admin\Pages\GymSettings;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\GymSetting;
use App\Models\Permission;
use App\Models\Trainer;
use App\Models\User;
use App\Services\ReportCacheService;
use App\Services\StaffAttendanceService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffPresentDayAndExportTest extends TestCase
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

    public function test_four_completed_hours_is_the_default_present_day_threshold(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER, 'Default Threshold');

        $this->createStaffSession($manager, '2026-11-26 09:00:00', '2026-11-26 12:00:00'); // 3h
        $this->createStaffSession($manager, '2026-11-27 09:00:00', '2026-11-27 11:00:00'); // 2h
        $this->createStaffSession($manager, '2026-11-28 09:00:00', '2026-11-28 12:00:00'); // 3h
        $this->createStaffSession($manager, '2026-11-28 13:00:00', '2026-11-28 14:00:00'); // 1h

        $this->assertSame(0, GymSetting::query()
            ->where('gym_id', $this->gym->id)
            ->where('key', StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY)
            ->count());

        $row = $this->service->summaries($this->gym)->firstWhere('user_id', $manager->id);

        $this->assertSame(9.0, $row['worked_hours']);
        $this->assertSame(4, $row['session_count']);
        // Only the date whose completed sessions total at least four hours counts.
        $this->assertSame(1, $row['days_present']);
    }

    public function test_custom_threshold_is_applied_and_recomputed_when_it_changes(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER, 'Custom Threshold');

        $this->createStaffSession($manager, '2026-11-27 09:00:00', '2026-11-27 14:00:00'); // 5h
        $this->createStaffSession($manager, '2026-11-28 09:00:00', '2026-11-28 12:00:00'); // 3h
        $this->createStaffSession($manager, '2026-11-28 13:00:00', '2026-11-28 15:00:00'); // 2h
        $this->createStaffSession($manager, '2026-11-28 16:00:00', '2026-11-28 17:00:00'); // 1h

        $setting = GymSetting::query()->create([
            'gym_id' => $this->gym->id,
            'key' => StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY,
            'value' => '6',
            'type' => 'float',
        ]);

        $row = $this->service->summaries($this->gym)->firstWhere('user_id', $manager->id);
        $this->assertSame(1, $row['days_present']);
        $this->assertSame(11.0, $row['worked_hours']);

        $setting->update(['value' => '5']);

        $row = $this->service->summaries($this->gym)->firstWhere('user_id', $manager->id);
        $this->assertSame(2, $row['days_present']);
        $this->assertSame(11.0, $row['worked_hours']);
    }

    public function test_settings_page_defaults_to_four_and_saving_the_threshold_refreshes_cached_figures(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        setPermissionsTeamId($this->gym->id);

        $user = User::factory()->create();
        $user->gyms()->attach($this->gym->id, ['role' => DefaultRole::GYM_OWNER->value, 'active' => true]);
        $user->assignRole(SpatieRole::query()->firstOrCreate([
            'name' => DefaultRole::GYM_OWNER->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]));
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user);
        Filament::setTenant($this->gym);

        $key = StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY;
        $cacheKey = ReportCacheService::getStaffAttendanceStatsCacheKey($this->gym->id);

        Livewire::test(GymSettings::class)
            ->assertFormSet([$key => 4.0]);

        Cache::put($cacheKey, ['days_present' => 99], now()->addMinutes(15));
        Cache::put("illuminate:cache:flexible:created:{$cacheKey}", now()->getTimestamp(), now()->addMinutes(15));

        Livewire::test(GymSettings::class)
            ->fillForm([$key => '6'])
            ->call('save');

        $this->assertSame('6', GymSetting::query()
            ->where('gym_id', $this->gym->id)
            ->where('key', $key)
            ->value('value'));
        $this->assertFalse(Cache::has($cacheKey));
        $this->assertFalse(Cache::has("illuminate:cache:flexible:created:{$cacheKey}"));
    }

    public function test_same_numeric_id_on_another_subject_type_is_not_counted_as_staff(): void
    {
        $manager = $this->staff(DefaultRole::MANAGER, 'Type Scoped');

        $this->attendance(GymMember::class, $manager->id, '2026-11-28 09:00:00', '2026-11-28 17:00:00');
        $this->attendance(Trainer::class, 99999, '2026-11-28 09:00:00', '2026-11-28 17:00:00');
        $this->createStaffSession($manager, '2026-11-28 09:00:00', '2026-11-28 10:00:00');

        $row = $this->service->summaries($this->gym)->firstWhere('user_id', $manager->id);

        $this->assertSame(1, $row['session_count']);
        $this->assertSame(1.0, $row['worked_hours']);
        $this->assertSame(0, $row['days_present']);
    }

    public function test_filtered_csv_export_contains_days_present_hours_sessions_and_breaks(): void
    {
        $first = $this->staff(DefaultRole::MANAGER, 'Manager Alpha');
        $second = $this->staff(DefaultRole::MANAGER, 'Manager Beta');
        $receptionist = $this->staff(DefaultRole::RECEPTIONIST, 'Receptionist Gamma');

        GymSetting::query()->create([
            'gym_id' => $this->gym->id,
            'key' => StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY,
            'value' => '4',
            'type' => 'float',
        ]);

        $this->createStaffSession($first, '2026-11-27 09:00:00', '2026-11-27 11:00:00');
        $this->createStaffSession($first, '2026-11-28 09:00:00', '2026-11-28 12:00:00', [
            'break_punches' => [
                ['status' => 2, 'at' => '2026-11-28T10:00:00+00:00', 'device_id' => 1],
                ['status' => 3, 'at' => '2026-11-28T11:00:00+00:00', 'device_id' => 1],
            ],
        ]);
        $this->createStaffSession($first, '2026-11-28 13:00:00', '2026-11-28 14:00:00');
        $this->createStaffSession($second, '2026-11-28 09:00:00', '2026-11-28 13:00:00');
        $this->createStaffSession($receptionist, '2026-11-28 09:00:00', '2026-11-28 14:00:00');

        $export = new StaffAttendanceReportExport($this->gym, [
            'role' => DefaultRole::MANAGER->value,
            'from' => '2026-11-28',
            'to' => '2026-11-28',
        ]);

        $csv = ExcelFacade::raw($export, Excel::CSV);

        foreach (['Days Present', 'Worked Hours', 'Sessions', 'Breaks'] as $heading) {
            $this->assertStringContainsString($heading, $csv);
        }

        $alpha = $this->csvRowFor($csv, 'Manager Alpha');
        $this->assertSame(4.0, (float) $alpha['Worked Hours']);
        $this->assertSame(1, (int) $alpha['Days Present']);
        $this->assertSame(2, (int) $alpha['Sessions']);
        $this->assertSame(2, (int) $alpha['Breaks']);

        $beta = $this->csvRowFor($csv, 'Manager Beta');
        $this->assertSame(4.0, (float) $beta['Worked Hours']);
        $this->assertSame(1, (int) $beta['Days Present']);
        $this->assertSame(1, (int) $beta['Sessions']);
        $this->assertSame(0, (int) $beta['Breaks']);

        $this->assertStringNotContainsString('Receptionist Gamma', $csv);
    }

    public function test_filament_table_recomputes_present_days_when_the_threshold_changes(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        setPermissionsTeamId($this->gym->id);

        $manager = $this->staff(DefaultRole::MANAGER, 'Table Manager');
        $role = SpatieRole::query()->firstOrCreate([
            'name' => DefaultRole::MANAGER->value,
            'guard_name' => 'web',
            'gym_id' => $this->gym->id,
        ]);
        $role->givePermissionTo(Permission::query()->firstOrCreate([
            'name' => 'view_any_staff_attendance',
            'guard_name' => 'web',
        ]));
        $manager->assignRole($role);
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($manager);
        Filament::setTenant($this->gym);

        $this->createStaffSession($manager, '2026-11-27 09:00:00', '2026-11-27 11:00:00'); // 2h
        $this->createStaffSession($manager, '2026-11-28 09:00:00', '2026-11-28 12:00:00'); // 3h
        $this->createStaffSession($manager, '2026-11-28 13:00:00', '2026-11-28 14:00:00'); // 1h

        $row = fn () => Livewire::test(ListStaffAttendances::class)
            ->set('activeTab', 'all')
            ->instance()
            ->getTableRecords()
            ->firstWhere('id', $manager->id);

        $this->assertSame(1, (int) $row()->days_present);

        GymSetting::query()->create([
            'gym_id' => $this->gym->id,
            'key' => StaffAttendanceService::PRESENT_DAY_MIN_HOURS_KEY,
            'value' => '5',
            'type' => 'float',
        ]);

        $this->assertSame(0, (int) $row()->days_present);
    }

    /**
     * @return array<string, string>
     */
    private function csvRowFor(string $csv, string $name): array
    {
        $lines = preg_split('/\R/', trim($csv)) ?: [];
        $headings = str_getcsv($lines[0]);

        foreach (array_slice($lines, 1) as $line) {
            $values = str_getcsv($line);
            if (($values[0] ?? null) === $name) {
                return array_combine($headings, $values);
            }
        }

        $this->fail("No CSV row for {$name}");
    }

    private function staff(DefaultRole $role, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->gyms()->attach($this->gym->id, ['role' => $role->value, 'active' => true]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function createStaffSession(User $subject, string $from, string $to, array $extra = []): Attendances
    {
        return $subject->attendances()->create(array_merge([
            'gym_id' => $this->gym->id,
            'check_in_time' => Date::parse($from),
            'check_out_time' => Date::parse($to),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            'session_date' => Date::parse($from)->toDateString(),
        ], $extra));
    }

    private function attendance(string $type, int $subjectId, string $from, string $to): Attendances
    {
        return Attendances::query()->create([
            'gym_id' => $this->gym->id,
            'attendanceable_type' => $type,
            'attendanceable_id' => $subjectId,
            'check_in_time' => Date::parse($from),
            'check_out_time' => Date::parse($to),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            'session_date' => Date::parse($from)->toDateString(),
        ]);
    }
}
