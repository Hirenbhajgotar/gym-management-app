<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Events\Reports\AttendanceStatsUpdated;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Services\DashboardCacheService;
use App\Services\ReportCacheService;
use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class AttendanceCacheInvalidationTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const METADATA_PREFIX = 'illuminate:cache:flexible:created:';

    private const FILTERS = [
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-27',
    ];

    /** @var array<int, string> */
    private array $requestedRedisPatterns = [];

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([AttendanceStatsUpdated::class]);
        $this->requestedRedisPatterns = [];
    }

    public function test_creating_an_attendance_forgets_every_attendance_cache_entry_for_its_gym(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $keys = $this->attendanceCacheKeys($gym->id);

        $this->seedStaleCacheWithRedisPatterns($gym->id, $keys);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $this->assertCacheForgotten($keys);
        $this->assertRedisPatternsRequestedFor($gym->id);
        Event::assertDispatchedTimes(AttendanceStatsUpdated::class, 1);
        Event::assertDispatched(
            AttendanceStatsUpdated::class,
            fn (AttendanceStatsUpdated $event): bool => $event->gymId === $gym->id
        );
    }

    public function test_updating_an_attendance_forgets_every_attendance_cache_entry_for_its_gym(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $attendance = Attendances::query()->create($this->attendanceAttributes($gym, $member));
        $keys = $this->attendanceCacheKeys($gym->id);

        $this->seedStaleCacheWithRedisPatterns($gym->id, $keys);

        DB::transaction(fn () => $attendance->update([
            'check_out_time' => now(),
            'status' => AttendanceStatus::Completed,
        ]));

        $this->assertCacheForgotten($keys);
        $this->assertRedisPatternsRequestedFor($gym->id);
    }

    public function test_deleting_an_attendance_forgets_every_attendance_cache_entry_for_its_gym(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $attendance = Attendances::query()->create($this->attendanceAttributes($gym, $member));
        $keys = $this->attendanceCacheKeys($gym->id);

        $this->seedStaleCacheWithRedisPatterns($gym->id, $keys);

        DB::transaction(fn () => $attendance->delete());

        $this->assertCacheForgotten($keys);
        $this->assertRedisPatternsRequestedFor($gym->id);
    }

    public function test_statistics_widget_keys_are_forgotten_on_the_array_store(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $keys = [
            'widget:attendance_stats:gym:' . $gym->id . ':' . md5(GymMember::class),
            'widget:attendance_stats:gym:' . $gym->id . ':' . md5(Trainer::class),
        ];

        $this->seedStaleCache($keys);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $this->assertCacheForgotten($keys);
    }

    public function test_an_attendance_write_leaves_another_gyms_cache_entries_intact(): void
    {
        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $ownKeys = $this->attendanceCacheKeys($gym->id);
        $otherKeys = $this->attendanceCacheKeys($otherGym->id);

        $this->seedStaleCacheWithRedisPatterns($gym->id, [...$ownKeys, ...$otherKeys]);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $this->assertCacheForgotten($ownKeys);
        $this->assertRedisPatternsRequestedFor($gym->id);

        foreach ($otherKeys as $key) {
            $this->assertSame('stale', Cache::get($key), "Another gym's value {$key} must survive");
            $this->assertSame('stale-metadata', Cache::get(self::METADATA_PREFIX . $key));
        }
    }

    public function test_an_attendance_write_requests_wildcard_lookup_for_each_chart_and_widget_key(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $keys = $this->attendanceCacheKeys($gym->id);

        $this->seedStaleCacheWithRedisPatterns($gym->id, $keys);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $cachePrefix = (string) config('cache.prefix');

        foreach (['widget:attendance_trend:gym:', 'widget:attendance_heatmap:gym:', 'widget:attendance_stats:gym:'] as $pattern) {
            $this->assertContains(
                $cachePrefix . $pattern . $gym->id . ':*',
                $this->requestedRedisPatterns
            );
        }
        $this->assertCacheForgotten($keys);
    }

    /**
     * @return array<int, string>
     */
    private function attendanceCacheKeys(int $gymId): array
    {
        $filterHash = md5((string) json_encode(self::FILTERS));

        return [
            ReportCacheService::ATTENDANCE_STATS . $gymId . ':2026-11-27',
            ReportCacheService::ATTENDANCE_SUMMARY . $gymId . ':' . $filterHash,
            ReportCacheService::HOURLY_DISTRIBUTION . $gymId . ':2026-11-27',
            ReportCacheService::INSIGHTS . $gymId,
            ReportCacheService::GYM_HEALTH_SCORE . $gymId,
            DashboardCacheService::ATTENDANCE_STATS . $gymId,
            'widget:attendance_trend:gym:' . $gymId . ':' . $filterHash,
            'widget:attendance_heatmap:gym:' . $gymId . ':' . $filterHash,
            'widget:attendance_stats:gym:' . $gymId . ':' . md5(GymMember::class),
            'widget:attendance_stats:gym:' . $gymId . ':' . md5(Trainer::class),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function wildcardPatterns(int $gymId): array
    {
        return [
            ReportCacheService::ATTENDANCE_STATS . $gymId . '*',
            ReportCacheService::ATTENDANCE_SUMMARY . $gymId . ':*',
            ReportCacheService::HOURLY_DISTRIBUTION . $gymId . ':*',
            'widget:attendance_trend:gym:' . $gymId . ':*',
            'widget:attendance_heatmap:gym:' . $gymId . ':*',
            'widget:attendance_stats:gym:' . $gymId . ':*',
        ];
    }

    /**
     * The array cache store cannot exercise Redis wildcard lookup, so the
     * connection is mocked while Cache::forget() still delegates to the real
     * array store. This mirrors production's Redis-only invalidation path.
     *
     * @param  array<int, string>  $keys
     */
    private function seedStaleCacheWithRedisPatterns(int $gymId, array $keys): void
    {
        $this->seedStaleCache($keys);

        $filterHash = md5((string) json_encode(self::FILTERS));
        $patternsByKey = [
            ReportCacheService::ATTENDANCE_STATS . $gymId . ':2026-11-27' => ReportCacheService::ATTENDANCE_STATS . $gymId . '*',
            ReportCacheService::ATTENDANCE_SUMMARY . $gymId . ':' . $filterHash => ReportCacheService::ATTENDANCE_SUMMARY . $gymId . ':*',
            ReportCacheService::HOURLY_DISTRIBUTION . $gymId . ':2026-11-27' => ReportCacheService::HOURLY_DISTRIBUTION . $gymId . ':*',
            'widget:attendance_trend:gym:' . $gymId . ':' . $filterHash => 'widget:attendance_trend:gym:' . $gymId . ':*',
            'widget:attendance_heatmap:gym:' . $gymId . ':' . $filterHash => 'widget:attendance_heatmap:gym:' . $gymId . ':*',
            'widget:attendance_stats:gym:' . $gymId . ':' . md5(GymMember::class) => 'widget:attendance_stats:gym:' . $gymId . ':*',
            'widget:attendance_stats:gym:' . $gymId . ':' . md5(Trainer::class) => 'widget:attendance_stats:gym:' . $gymId . ':*',
        ];

        $matches = [];
        foreach ($patternsByKey as $key => $pattern) {
            $this->addRedisMatches($matches, $pattern, [$key]);
        }

        foreach ($this->wildcardPatterns($gymId) as $pattern) {
            $this->addRedisMatches($matches, $pattern, []);
        }

        $redisConnection = Mockery::mock();
        $redisConnection->shouldReceive('keys')->andReturnUsing(
            function (string $pattern) use ($matches): array {
                $this->requestedRedisPatterns[] = $pattern;

                return $matches[$pattern] ?? [];
            }
        );

        $realCache = Cache::getFacadeRoot();
        Cache::shouldReceive('getStore')->andReturn(Mockery::mock(RedisStore::class));
        Cache::shouldReceive('forget')->andReturnUsing(
            fn (string $key): bool => $realCache->forget($key)
        );
        Cache::shouldReceive('get')->andReturnUsing(
            fn (string $key, mixed $default = null): mixed => $realCache->get($key, $default)
        );
        Cache::shouldReceive('flush')->andReturnUsing(fn () => $realCache->flush());
        Redis::shouldReceive('connection')->andReturn($redisConnection);
    }

    /**
     * @param  array<string, array<int, string>>  $matches
     * @param  array<int, string>  $keys
     */
    private function addRedisMatches(array &$matches, string $pattern, array $keys): void
    {
        $cachePrefix = (string) config('cache.prefix');
        $redisPrefix = (string) config('database.redis.options.prefix');
        $metadataPattern = self::METADATA_PREFIX . rtrim($pattern, '*') . '*';

        $matches[$cachePrefix . $pattern] ??= [];
        $matches[$cachePrefix . $metadataPattern] ??= [];

        foreach ($keys as $key) {
            $matches[$cachePrefix . $pattern][] = $redisPrefix . $cachePrefix . $key;
            $matches[$cachePrefix . $metadataPattern][] = $redisPrefix . $cachePrefix . self::METADATA_PREFIX . $key;
        }
    }

    private function assertRedisPatternsRequestedFor(int $gymId): void
    {
        $cachePrefix = (string) config('cache.prefix');

        foreach ($this->wildcardPatterns($gymId) as $pattern) {
            $this->assertContains($cachePrefix . $pattern, $this->requestedRedisPatterns);
        }
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function seedStaleCache(array $keys): void
    {
        foreach ($keys as $key) {
            Cache::forever($key, 'stale');
            Cache::forever(self::METADATA_PREFIX . $key, 'stale-metadata');
        }
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function assertCacheForgotten(array $keys): void
    {
        foreach ($keys as $key) {
            $this->assertNull(Cache::get($key), "Cached value {$key} should be invalidated");
            $this->assertNull(Cache::get(self::METADATA_PREFIX . $key), "Flexible metadata for {$key} should be invalidated");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceAttributes(Gym $gym, GymMember $member): array
    {
        return [
            'gym_id' => $gym->id,
            'attendanceable_type' => GymMember::class,
            'attendanceable_id' => $member->id,
            'check_in_time' => now(),
            'status' => AttendanceStatus::Present,
            'check_in_result' => 'granted',
        ];
    }
}
