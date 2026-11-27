<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Admin\Clusters\Reports\Widgets;

use App\Enums\AttendanceStatus;
use App\Events\Reports\AttendanceStatsUpdated;
use App\Filament\Admin\Clusters\Reports\Widgets\AttendanceHeatmapChart;
use App\Filament\Admin\Clusters\Reports\Widgets\AttendanceTrendChart;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\User;
use App\Services\ReportCacheService;
use Filament\Facades\Filament;
use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Mockery;
use ReflectionMethod;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class AttendanceChartsRealtimeTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const METADATA_PREFIX = 'illuminate:cache:flexible:created:';

    private const FILTERS = [
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-27',
    ];

    private Gym $gym;

    private object $realCacheManager;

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

        foreach ([new AttendanceTrendChart(), new AttendanceHeatmapChart()] as $widget) {
            $listeners = (new ReflectionMethod($widget, 'getListeners'))->invoke($widget);

            $this->assertArrayHasKey($expectedEvent, $listeners);
            $this->assertSame('$refresh', $listeners[$expectedEvent]);
        }
    }

    public function test_check_in_invalidates_cached_series_and_the_next_read_includes_the_new_attendance(): void
    {
        Event::fake([AttendanceStatsUpdated::class]);

        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $trendKey = ReportCacheService::getAttendanceTrendCacheKey($this->gym->id, self::FILTERS);
        $heatmapKey = ReportCacheService::getAttendanceHeatmapCacheKey($this->gym->id, self::FILTERS);

        $trendBefore = $this->chartData(new AttendanceTrendChart());
        $heatmapBefore = $this->chartData(new AttendanceHeatmapChart());

        $this->assertSame([], $trendBefore['labels']);
        $this->assertSame(0, array_sum($heatmapBefore['datasets'][0]['data']));

        $this->mockRedisWildcardLookup([$trendKey, $heatmapKey]);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($member)));

        $this->assertNull(Cache::get($trendKey));
        $this->assertNull(Cache::get($heatmapKey));
        $this->assertNull(Cache::get(self::METADATA_PREFIX . $trendKey));
        $this->assertNull(Cache::get(self::METADATA_PREFIX . $heatmapKey));

        $this->restoreCacheFacade();

        Event::assertDispatchedTimes(AttendanceStatsUpdated::class, 1);
        Event::assertDispatched(
            AttendanceStatsUpdated::class,
            fn (AttendanceStatsUpdated $event): bool => $event->gymId === $this->gym->id
        );

        $trendAfter = $this->chartData(new AttendanceTrendChart());

        $this->assertSame(['Nov 27'], $trendAfter['labels']);
        $this->assertSame([1], $trendAfter['datasets'][0]['data']);

        $heatmapAfter = $this->chartData(new AttendanceHeatmapChart());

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
                    Cache::forever($key, 'stale');
                    Cache::forever(self::METADATA_PREFIX . $key, 'stale-metadata');
                }
            }
        }

        $this->mockRedisWildcardLookup($allKeys);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($member)));

        foreach ($keysByGym[$this->gym->id] as $key) {
            $this->assertNull(Cache::get($key));
            $this->assertNull(Cache::get(self::METADATA_PREFIX . $key));
        }

        foreach ($keysByGym[$otherGym->id] as $key) {
            $this->assertSame('stale', Cache::get($key));
            $this->assertSame('stale-metadata', Cache::get(self::METADATA_PREFIX . $key));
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
                $this->attendanceAttributes($member),
                ['check_in_time' => $checkInTime]
            )));
        }

        $wideFilters = ['start_date' => '2026-11-01', 'end_date' => '2026-11-27'];
        $narrowFilters = ['start_date' => '2026-11-20', 'end_date' => '2026-11-27'];

        $wideTrend = $this->chartData(new AttendanceTrendChart(), $wideFilters);
        $narrowTrend = $this->chartData(new AttendanceTrendChart(), $narrowFilters);
        $wideHeatmap = $this->chartData(new AttendanceHeatmapChart(), $wideFilters);
        $narrowHeatmap = $this->chartData(new AttendanceHeatmapChart(), $narrowFilters);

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

    public function test_charts_keep_their_existing_flexible_cache_lifetimes(): void
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);

        $trendBefore = $this->chartData(new AttendanceTrendChart());
        $heatmapBefore = $this->chartData(new AttendanceHeatmapChart());

        // Insert without the model observer so the cached values stay stale.
        DB::table('attendances')->insert(array_merge($this->attendanceAttributes($member), [
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        Date::setTestNow('2026-11-27 12:11:00');
        $this->assertSame($trendBefore, $this->chartData(new AttendanceTrendChart()));

        Date::setTestNow('2026-11-27 12:16:00');
        $this->assertSame($heatmapBefore, $this->chartData(new AttendanceHeatmapChart()));

        Date::setTestNow('2026-11-27 12:31:00');
        $this->assertSame([1], $this->chartData(new AttendanceTrendChart())['datasets'][0]['data']);

        Date::setTestNow('2026-11-27 13:01:00');
        $this->assertSame(1, array_sum($this->chartData(new AttendanceHeatmapChart())['datasets'][0]['data']));
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @return array<string, mixed>
     */
    private function chartData(object $widget, ?array $filters = null): array
    {
        $widget->filters = $filters ?? self::FILTERS;

        return (new ReflectionMethod($widget, 'getData'))->invoke($widget);
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceAttributes(GymMember $member): array
    {
        return [
            'gym_id' => $this->gym->id,
            'attendanceable_type' => GymMember::class,
            'attendanceable_id' => $member->id,
            'check_in_time' => now(),
            'status' => AttendanceStatus::Present,
            'check_in_result' => 'granted',
        ];
    }

    /**
     * The array store cannot look up wildcard keys, so the Redis connection is
     * mocked while Cache::flexible() keeps using the real array store.
     *
     * @param  array<int, string>  $keys
     */
    private function mockRedisWildcardLookup(array $keys): void
    {
        $cachePrefix = (string) config('cache.prefix');
        $redisPrefix = (string) config('database.redis.options.prefix');
        $matches = [];

        foreach ($keys as $key) {
            foreach ([ReportCacheService::WIDGET_ATTENDANCE_TREND, ReportCacheService::WIDGET_ATTENDANCE_HEATMAP] as $prefix) {
                if (! str_starts_with($key, $prefix)) {
                    continue;
                }

                $gymId = explode(':', substr($key, strlen($prefix)), 2)[0];

                foreach (['', self::METADATA_PREFIX] as $metadataPrefix) {
                    $pattern = $cachePrefix . $metadataPrefix . $prefix . $gymId . ':*';
                    $matches[$pattern][] = $redisPrefix . $cachePrefix . $metadataPrefix . $key;
                }
            }
        }

        $redisConnection = Mockery::mock();
        $redisConnection->shouldReceive('keys')->andReturnUsing(
            fn (string $pattern): array => $matches[$pattern] ?? []
        );

        $this->realCacheManager = Cache::getFacadeRoot();
        Cache::shouldReceive('getStore')->andReturn(Mockery::mock(RedisStore::class));
        Cache::shouldReceive('forget')->andReturnUsing(
            fn (string $key): bool => $this->realCacheManager->forget($key)
        );
        Cache::shouldReceive('get')->andReturnUsing(
            fn (string $key, mixed $default = null): mixed => $this->realCacheManager->get($key, $default)
        );
        Cache::shouldReceive('flush')->andReturnUsing(fn (): bool => $this->realCacheManager->flush());
        Redis::shouldReceive('connection')->andReturn($redisConnection);
    }

    private function restoreCacheFacade(): void
    {
        Cache::swap($this->realCacheManager);
    }
}
