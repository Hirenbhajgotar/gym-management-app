<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Reports\Widgets;

use App\Events\Reports\AttendanceStatsUpdated;
use App\Filament\Admin\Clusters\Reports\Widgets\AttendanceHeatmapChart;
use App\Filament\Admin\Clusters\Reports\Widgets\AttendanceTrendChart;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use App\Services\ReportCacheService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Concerns\MocksFlexibleAttendanceCache;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class AttendanceChartsRealtimeTest extends TestCase
{
    use MocksFlexibleAttendanceCache;
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-11-27 12:00:00');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->gym = Gym::factory()->create();
        $this->actingAs(User::factory()->create());
        Filament::setTenant($this->gym);
    }

    public function test_both_charts_listen_for_gym_private_attendance_updates(): void
    {
        $expectedEvent = "echo-private:reports.{$this->gym->id},.AttendanceStatsUpdated";

        foreach ([AttendanceTrendChart::class, AttendanceHeatmapChart::class] as $chartClass) {
            $widget = Livewire::test($chartClass)->instance();
            $listeners = (new ReflectionMethod($widget, 'getListeners'))->invoke($widget);

            $this->assertArrayHasKey($expectedEvent, $listeners);
            $this->assertSame('$refresh', $listeners[$expectedEvent]);
        }
    }

    public function test_check_in_invalidates_cached_series_and_the_next_read_includes_the_new_attendance(): void
    {
        Event::fake([AttendanceStatsUpdated::class]);

        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $trendKey = ReportCacheService::getAttendanceTrendCacheKey($this->gym->id, self::ATTENDANCE_FILTERS);
        $heatmapKey = ReportCacheService::getAttendanceHeatmapCacheKey($this->gym->id, self::ATTENDANCE_FILTERS);

        $trendBefore = $this->chartData(AttendanceTrendChart::class);
        $heatmapBefore = $this->chartData(AttendanceHeatmapChart::class);

        $this->assertSame([], $trendBefore['labels']);
        $this->assertSame(0, array_sum($heatmapBefore['datasets'][0]['data']));

        $this->mockFlexibleCacheLookup([
            $trendKey,
            $heatmapKey,
            self::FLEXIBLE_METADATA_PREFIX . $trendKey,
            self::FLEXIBLE_METADATA_PREFIX . $heatmapKey,
        ]);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($this->gym, $member)));

        $this->assertNull(Cache::get($trendKey));
        $this->assertNull(Cache::get($heatmapKey));
        $this->assertNull(Cache::get(self::FLEXIBLE_METADATA_PREFIX . $trendKey));
        $this->assertNull(Cache::get(self::FLEXIBLE_METADATA_PREFIX . $heatmapKey));

        $this->restoreCacheFacade();

        Event::assertDispatchedTimes(AttendanceStatsUpdated::class, 1);
        Event::assertDispatched(
            AttendanceStatsUpdated::class,
            fn (AttendanceStatsUpdated $event): bool => $event->gymId === $this->gym->id
        );

        $trendAfter = $this->chartData(AttendanceTrendChart::class);

        $this->assertSame(['Nov 27'], $trendAfter['labels']);
        $this->assertSame([1], $trendAfter['datasets'][0]['data']);

        $heatmapAfter = $this->chartData(AttendanceHeatmapChart::class);

        $this->assertSame(1, array_sum($heatmapAfter['datasets'][0]['data']));
    }

    public function test_check_in_clears_every_filter_variant_of_both_charts_for_its_gym_only(): void
    {
        Event::fake([AttendanceStatsUpdated::class]);

        $otherGym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $earlyFilters = ['start_date' => '2026-11-01', 'end_date' => '2026-11-10'];
        $lateFilters = ['start_date' => '2026-11-11', 'end_date' => '2026-11-27'];

        $keysByGym = [];
        $allKeys = [];

        foreach ([$this->gym->id, $otherGym->id] as $gymId) {
            foreach ([$earlyFilters, $lateFilters] as $filters) {
                foreach ([
                    ReportCacheService::getAttendanceTrendCacheKey($gymId, $filters),
                    ReportCacheService::getAttendanceHeatmapCacheKey($gymId, $filters),
                ] as $key) {
                    $keysByGym[$gymId][] = $key;
                    $allKeys[] = $key;
                }
            }
        }

        $this->seedStaleFlexibleCache($allKeys);
        $this->mockFlexibleCacheLookup([
            ...$allKeys,
            ...array_map(fn (string $key): string => self::FLEXIBLE_METADATA_PREFIX . $key, $allKeys),
        ]);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($this->gym, $member)));

        foreach ($keysByGym[$this->gym->id] as $key) {
            $this->assertNull(Cache::get($key));
            $this->assertNull(Cache::get(self::FLEXIBLE_METADATA_PREFIX . $key));
        }

        foreach ($keysByGym[$otherGym->id] as $key) {
            $this->assertSame('stale', Cache::get($key));
            $this->assertSame('stale-metadata', Cache::get(self::FLEXIBLE_METADATA_PREFIX . $key));
        }

        Event::assertDispatched(
            AttendanceStatsUpdated::class,
            fn (AttendanceStatsUpdated $event): bool => $event->gymId === $this->gym->id
        );

        $this->restoreCacheFacade();
    }

    public function test_charts_keep_series_separate_for_each_selected_date_range(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);

        foreach (['2026-11-10 09:00:00', '2026-11-20 09:00:00'] as $checkInTime) {
            DB::transaction(fn () => Attendances::query()->create(array_merge(
                $this->attendanceAttributes($this->gym, $member),
                ['check_in_time' => $checkInTime]
            )));
        }

        $wideFilters = ['start_date' => '2026-11-01', 'end_date' => '2026-11-27'];
        $narrowFilters = ['start_date' => '2026-11-20', 'end_date' => '2026-11-27'];

        $wideTrend = $this->chartData(AttendanceTrendChart::class, $wideFilters);
        $narrowTrend = $this->chartData(AttendanceTrendChart::class, $narrowFilters);
        $wideHeatmap = $this->chartData(AttendanceHeatmapChart::class, $wideFilters);
        $narrowHeatmap = $this->chartData(AttendanceHeatmapChart::class, $narrowFilters);

        $this->assertCount(2, $wideTrend['labels']);
        $this->assertSame([1, 1], $wideTrend['datasets'][0]['data']);
        $this->assertSame(['Nov 20'], $narrowTrend['labels']);
        $this->assertSame([1], $narrowTrend['datasets'][0]['data']);
        $this->assertSame(2, array_sum($wideHeatmap['datasets'][0]['data']));
        $this->assertSame(1, array_sum($narrowHeatmap['datasets'][0]['data']));

        $this->assertNotSame(
            ReportCacheService::getAttendanceTrendCacheKey($this->gym->id, $wideFilters),
            ReportCacheService::getAttendanceTrendCacheKey($this->gym->id, $narrowFilters)
        );
        $this->assertNotSame(
            ReportCacheService::getAttendanceHeatmapCacheKey($this->gym->id, $wideFilters),
            ReportCacheService::getAttendanceHeatmapCacheKey($this->gym->id, $narrowFilters)
        );
    }

    /**
     * Writes made through the query builder bypass the observer, so the cached
     * series stay stale until their flexible cache windows elapse.
     */
    public function test_charts_keep_their_existing_flexible_cache_lifetimes(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);

        $trendBefore = $this->chartData(AttendanceTrendChart::class);
        $heatmapBefore = $this->chartData(AttendanceHeatmapChart::class);

        Attendances::query()->insert(array_merge($this->attendanceAttributes($this->gym, $member), [
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        Date::setTestNow('2026-11-27 12:11:00');
        $this->assertSame($trendBefore, $this->chartData(AttendanceTrendChart::class));

        Date::setTestNow('2026-11-27 12:16:00');
        $this->assertSame($heatmapBefore, $this->chartData(AttendanceHeatmapChart::class));

        Date::setTestNow('2026-11-27 12:31:00');
        $this->assertSame([1], $this->chartData(AttendanceTrendChart::class)['datasets'][0]['data']);

        Date::setTestNow('2026-11-27 13:01:00');
        $this->assertSame(1, array_sum($this->chartData(AttendanceHeatmapChart::class)['datasets'][0]['data']));
    }

    /**
     * The chart widgets' getData() is a protected Filament API with no public
     * accessor, so exact data-shape assertions require reflecting on the
     * component created by Livewire::test().
     *
     * @param  class-string  $widgetClass
     * @param  array<string, mixed>|null  $filters
     * @return array<string, mixed>
     */
    private function chartData(string $widgetClass, ?array $filters = null): array
    {
        $widget = Livewire::test($widgetClass)
            ->set('filters', $filters ?? self::ATTENDANCE_FILTERS)
            ->instance();

        return (new ReflectionMethod($widget, 'getData'))->invoke($widget);
    }
}
