<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Reports\Pages;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Reports\Pages\AttendanceReports;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class AttendanceReportsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private User $gymOwner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        setPermissionsTeamId($this->gym->id);

        Role::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');

        $this->gymOwner = User::factory()->gymOwner()->create([
            'email_verified_at' => now(),
        ]);
        $this->gymOwner->gyms()->attach($this->gym->id, ['role' => DefaultRole::GYM_OWNER->value]);

        $this->actingAs($this->gymOwner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);
    }

    public function test_summary_stats_returns_numeric_avg_duration_when_sessions_are_completed(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);

        Attendances::query()->create([
            'gym_id' => $this->gym->id,
            'attendanceable_type' => GymMember::class,
            'attendanceable_id' => $member->id,
            'check_in_time' => now()->subHour(),
            'check_out_time' => now(),
            'status' => AttendanceStatus::Present,
        ]);

        $filters = [
            'start_date' => now()->subMonth()->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ];

        $page = new AttendanceReports();
        $page->manualGymId = $this->gym->id;
        $page->filters = $filters;

        Cache::forget('reports:member_attendance_summary:gym:' . $this->gym->id . ':' . md5((string) json_encode($filters)));

        $stats = $page->getSummaryStats();

        $this->assertArrayHasKey('avg_duration_minutes', $stats);
        $this->assertIsFloat($stats['avg_duration_minutes']);
        $this->assertGreaterThan(0, $stats['avg_duration_minutes']);
    }

    public function test_summary_stats_defaults_avg_duration_to_zero_when_no_sessions_completed(): void
    {
        $filters = [
            'start_date' => now()->subMonth()->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ];

        $page = new AttendanceReports();
        $page->manualGymId = $this->gym->id;
        $page->filters = $filters;

        Cache::forget('reports:member_attendance_summary:gym:' . $this->gym->id . ':' . md5((string) json_encode($filters)));

        $stats = $page->getSummaryStats();

        $this->assertSame(0.0, $stats['avg_duration_minutes']);
    }

    public function test_summary_stats_count_only_member_attendance(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $staff = User::factory()->create();

        foreach ([$member, $staff] as $subject) {
            Attendances::query()->create([
                'gym_id' => $this->gym->id,
                'attendanceable_type' => $subject::class,
                'attendanceable_id' => $subject->id,
                'check_in_time' => now()->subHour(),
                'status' => AttendanceStatus::Present,
            ]);
        }

        $filters = [
            'start_date' => now()->subDays(3)->format('Y-m-d'),
            'end_date' => now()->format('Y-m-d'),
        ];

        $page = new AttendanceReports();
        $page->manualGymId = $this->gym->id;
        $page->filters = $filters;

        foreach (['attendance_summary', 'member_attendance_summary'] as $prefix) {
            Cache::forget('reports:' . $prefix . ':gym:' . $this->gym->id . ':' . md5((string) json_encode($filters)));
        }

        $stats = $page->getSummaryStats();

        $this->assertSame(1, $stats['total_check_ins']);
        $this->assertSame(1, $stats['unique_members']);
    }
}
