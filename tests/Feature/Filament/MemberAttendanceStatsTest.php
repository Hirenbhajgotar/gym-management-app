<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\AttendanceStatus;
use App\Enums\PaymentStatus;
use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Widgets\MemberAttendanceStats;
use App\Filament\Admin\Clusters\Attendances\Resources\TrainerAttendanceResource\Widgets\TrainerAttendanceStats;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Date;
use ReflectionMethod;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class MemberAttendanceStatsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-24 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->gym = Gym::factory()->create();
        $this->actingAs(User::factory()->create());
        Filament::setTenant($this->gym);
    }

    public function test_attendance_stats_widgets_have_no_polling_interval(): void
    {
        $memberWidget = new MemberAttendanceStats();
        $trainerWidget = new TrainerAttendanceStats();

        $this->assertNull((new ReflectionMethod($memberWidget, 'getPollingInterval'))->invoke($memberWidget));
        $this->assertNull((new ReflectionMethod($trainerWidget, 'getPollingInterval'))->invoke($trainerWidget));
    }

    public function test_member_widget_reports_zero_absent_for_the_approved_scenario(): void
    {
        $stefan = $this->member([
            'name' => 'Stefan',
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
            'payment_status' => PaymentStatus::COMPLETED,
        ]);
        $stefan->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'check_out_time' => now(),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
        ]);

        $this->member([
            'name' => 'Caleb',
            'membership_start' => now()->subYear(),
            'membership_end' => now()->subDay(),
            'payment_status' => PaymentStatus::EXPIRED,
        ]);

        $this->member([
            'name' => 'Mollie',
            'membership_end' => null,
            'payment_status' => PaymentStatus::PENDING,
        ]);

        $stats = $this->stats(new MemberAttendanceStats());

        $this->assertSame(0, $stats[0]->getValue());
        $this->assertSame(1, $stats[1]->getValue());
        $this->assertSame(0, $stats[2]->getValue());
    }

    public function test_member_widget_hook_applies_only_eligible_members(): void
    {
        $eligible = $this->member([
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
            'payment_status' => PaymentStatus::COMPLETED,
        ]);
        $expired = $this->member([
            'membership_start' => now()->subYear(),
            'membership_end' => now()->subDay(),
            'payment_status' => PaymentStatus::COMPLETED,
        ]);

        $filter = $this->hook(new MemberAttendanceStats());

        $this->assertNotNull($filter);
        $ids = $filter(GymMember::query()->where('gym_id', $this->gym->id))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$eligible->id], $ids);
        $this->assertNotContains($expired->id, $ids);
    }

    public function test_trainer_widget_hook_is_null_and_trainers_still_count_as_absent_candidates(): void
    {
        $this->assertNull($this->hook(new TrainerAttendanceStats()));

        Trainer::factory()->count(2)->create(['gym_id' => $this->gym->id]);

        $stats = $this->stats(new TrainerAttendanceStats());

        $this->assertSame(2, $stats[2]->getValue());
    }

    /**
     * @return array<int, Stat>
     */
    private function stats(object $widget): array
    {
        return (new ReflectionMethod($widget, 'getStats'))->invoke($widget);
    }

    private function hook(object $widget): ?Closure
    {
        return (new ReflectionMethod($widget, 'getAbsentEligibilityFilter'))->invoke($widget);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes): GymMember
    {
        return GymMember::factory()->create(['gym_id' => $this->gym->id, ...$attributes]);
    }
}
