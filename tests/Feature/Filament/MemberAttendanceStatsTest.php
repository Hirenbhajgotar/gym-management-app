<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\AttendanceStatus;
use App\Enums\PaymentStatus;
use App\Events\Reports\AttendanceStatsUpdated;
use App\Filament\Admin\Clusters\Attendances\Resources\GymMemberAttendanceResource\Widgets\MemberAttendanceStats;
use App\Filament\Admin\Clusters\Attendances\Resources\TrainerAttendanceResource\Widgets\TrainerAttendanceStats;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use App\Services\ReportCacheService;
use Closure;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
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
        Livewire::test(MemberAttendanceStats::class)->assertDontSeeHtml('wire:poll');
        Livewire::test(TrainerAttendanceStats::class)->assertDontSeeHtml('wire:poll');
    }

    public function test_both_statistics_widgets_listen_on_the_gym_private_attendance_channel(): void
    {
        foreach ([MemberAttendanceStats::class, TrainerAttendanceStats::class] as $widgetClass) {
            $widget = Livewire::test($widgetClass)->instance();
            $listeners = (new ReflectionMethod($widget, 'getListeners'))->invoke($widget);

            $this->assertSame(
                '$refresh',
                $listeners["echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated"] ?? null
            );
        }
    }

    public function test_statistics_widgets_read_figures_from_their_central_cache_keys(): void
    {
        $memberKey = ReportCacheService::getAttendanceStatsCacheKey($this->gym->id, GymMember::class);
        $trainerKey = ReportCacheService::getAttendanceStatsCacheKey($this->gym->id, Trainer::class);

        $this->seedStatsCache($memberKey, [
            'active_count' => 1,
            'completed_count' => 2,
            'absent_count' => 3,
        ]);
        $this->seedStatsCache($trainerKey, [
            'active_count' => 4,
            'completed_count' => 5,
            'absent_count' => 6,
        ]);

        $this->assertSame([1, 2, 3], $this->values($this->stats(MemberAttendanceStats::class)));
        $this->assertSame([4, 5, 6], $this->values($this->stats(TrainerAttendanceStats::class)));
    }

    public function test_statistics_cache_uses_a_five_minute_stale_window_and_fifteen_minute_expiry(): void
    {
        $ttl = ReportCacheService::getAttendanceStatsCacheTtl();

        $this->assertSame(now()->addMinutes(5)->getTimestamp(), $ttl[0]->getTimestamp());
        $this->assertSame(now()->addMinutes(15)->getTimestamp(), $ttl[1]->getTimestamp());
    }

    public function test_an_attendance_write_invalidates_both_widgets_for_that_gym_and_refresh_follows(): void
    {
        Event::fake([AttendanceStatsUpdated::class]);

        $member = $this->member([
            'membership_start' => now()->subMonth(),
            'membership_end' => now()->addMonth(),
            'payment_status' => PaymentStatus::COMPLETED,
        ]);
        $otherGym = Gym::factory()->create();

        $memberKey = ReportCacheService::getAttendanceStatsCacheKey($this->gym->id, GymMember::class);
        $trainerKey = ReportCacheService::getAttendanceStatsCacheKey($this->gym->id, Trainer::class);
        $otherGymKey = ReportCacheService::getAttendanceStatsCacheKey($otherGym->id, GymMember::class);

        $this->stats(MemberAttendanceStats::class);
        $this->stats(TrainerAttendanceStats::class);
        $this->seedStatsCache($otherGymKey, ['active_count' => 42, 'completed_count' => 0, 'absent_count' => 0]);

        $this->assertTrue(Cache::has($memberKey));
        $this->assertTrue(Cache::has($trainerKey));

        DB::transaction(fn () => $member->attendances()->create([
            'gym_id' => $this->gym->id,
            'check_in_time' => now(),
            'status' => AttendanceStatus::Present,
            'check_in_result' => 'granted',
        ]));

        foreach ([$memberKey, $trainerKey] as $key) {
            $this->assertFalse(Cache::has($key));
            $this->assertFalse(Cache::has("illuminate:cache:flexible:created:{$key}"));
        }
        $this->assertTrue(Cache::has($otherGymKey));

        Event::assertDispatchedTimes(AttendanceStatsUpdated::class, 1);
        Event::assertDispatched(
            AttendanceStatsUpdated::class,
            fn (AttendanceStatsUpdated $event): bool => $event->gymId === $this->gym->id
        );

        $this->assertSame([1, 0, 0], $this->values($this->stats(MemberAttendanceStats::class)));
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

        $stats = $this->stats(MemberAttendanceStats::class);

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

        $filter = $this->hook(MemberAttendanceStats::class);

        $this->assertNotNull($filter);
        $ids = $filter(GymMember::query()->where('gym_id', $this->gym->id))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$eligible->id], $ids);
        $this->assertNotContains($expired->id, $ids);
    }

    public function test_trainer_widget_hook_is_null_and_trainers_still_count_as_absent_candidates(): void
    {
        Trainer::factory()->count(2)->create(['gym_id' => $this->gym->id]);

        $this->assertNull($this->hook(TrainerAttendanceStats::class));

        $stats = $this->stats(TrainerAttendanceStats::class);

        $this->assertSame(2, $stats[2]->getValue());
    }

    /**
     * The widget's getStats() is a protected Filament API with no public
     * accessor, so exact values are read from the Livewire-tested component.
     *
     * @param  class-string  $widgetClass
     * @return array<int, Stat>
     */
    private function stats(string $widgetClass): array
    {
        $widget = Livewire::test($widgetClass)->instance();

        return (new ReflectionMethod($widget, 'getStats'))->invoke($widget);
    }

    /**
     * @param  array<int, Stat>  $stats
     * @return array<int, mixed>
     */
    private function values(array $stats): array
    {
        return array_map(fn (Stat $stat): mixed => $stat->getValue(), $stats);
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function seedStatsCache(string $key, array $counts): void
    {
        Cache::put($key, $counts, now()->addMinutes(15));
        Cache::put("illuminate:cache:flexible:created:{$key}", now()->getTimestamp(), now()->addMinutes(15));
    }

    /**
     * The eligibility hook is protected and has no public accessor on the widget.
     *
     * @param  class-string  $widgetClass
     */
    private function hook(string $widgetClass): ?Closure
    {
        $widget = Livewire::test($widgetClass)->instance();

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
