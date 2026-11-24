<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\PaymentStatus;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Services\AttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class AttendanceTodayStatsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-24 12:00:00');

        $this->gym = Gym::factory()->create();
    }

    public function test_absent_count_uses_only_eligible_members_when_a_filter_is_supplied(): void
    {
        $checkedIn = $this->member();
        $this->attendance($checkedIn, AttendanceStatus::Completed, 'granted');

        $denied = $this->member();
        $this->attendance($denied, AttendanceStatus::Absent, 'denied');

        $this->member(['membership_end' => now()->subDay()]);

        $stats = $this->statsWithEligibilityFilter();

        $this->assertSame(1, $stats['absent_count']);
        $this->assertSame(1, $stats['completed_count']);
        $this->assertSame(0, $stats['active_count']);
    }

    public function test_denial_audit_row_does_not_clear_absence(): void
    {
        $denied = $this->member();
        $this->attendance($denied, AttendanceStatus::Absent, 'denied');

        $this->assertSame(1, $this->statsWithEligibilityFilter()['absent_count']);
    }

    public function test_manual_check_in_with_null_check_in_result_counts_as_checked_in(): void
    {
        $member = $this->member();
        $this->attendance($member, AttendanceStatus::Present, null);

        $this->assertSame(0, $this->statsWithEligibilityFilter()['absent_count']);
    }

    public function test_members_from_another_gym_are_excluded(): void
    {
        $this->member();

        GymMember::factory()->create([
            'gym_id' => Gym::factory()->create()->id,
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
            'payment_status' => PaymentStatus::COMPLETED,
        ]);

        $this->assertSame(1, $this->statsWithEligibilityFilter()['absent_count']);
    }

    public function test_no_filter_keeps_all_members_as_absent_candidates(): void
    {
        $checkedIn = $this->member();
        $this->attendance($checkedIn, AttendanceStatus::Completed, 'granted');
        $this->member();

        $stats = AttendanceService::getUserTypeStatsForToday($this->gym->id, GymMember::class, GymMember::class);

        $this->assertSame(1, $stats['absent_count']);
    }

    /**
     * @return array{active_count: int, absent_count: int, completed_count: int}
     */
    private function statsWithEligibilityFilter(): array
    {
        return AttendanceService::getUserTypeStatsForToday(
            $this->gym->id,
            GymMember::class,
            GymMember::class,
            fn (Builder $query): Builder => $query->eligibleForAttendance()
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes = []): GymMember
    {
        return GymMember::factory()->create([
            'gym_id' => $this->gym->id,
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
            'payment_status' => PaymentStatus::COMPLETED,
            ...$attributes,
        ]);
    }

    private function attendance(GymMember $member, AttendanceStatus $status, ?string $checkInResult): Attendances
    {
        return $member->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'check_out_time' => $status === AttendanceStatus::Present ? null : now(),
            'status' => $status,
            'check_in_result' => $checkInResult,
        ]);
    }
}
