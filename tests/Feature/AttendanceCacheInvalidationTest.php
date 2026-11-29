<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Events\Reports\AttendanceStatsUpdated;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\Trainer;
use App\Models\User;
use App\Services\DashboardCacheService;
use App\Services\ReportCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\MocksFlexibleAttendanceCache;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class AttendanceCacheInvalidationTest extends TestCase
{
    use MocksFlexibleAttendanceCache;
    use ReusesMigratedTestDatabase;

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

        $this->seedStaleCacheWithWildcardLookup($keys);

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

        $this->seedStaleCacheWithWildcardLookup($keys);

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

        $this->seedStaleCacheWithWildcardLookup($keys);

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
            'widget:attendance_stats:gym:' . $gym->id . ':' . md5(User::class),
            ReportCacheService::getStaffAttendanceStatsCacheKey($gym->id),
        ];

        $this->seedStaleFlexibleCache($keys);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $this->assertCacheForgotten($keys);
    }

    public function test_tab_count_keys_are_forgotten_on_the_array_store(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $keys = [
            ReportCacheService::getAttendanceTabCountsCacheKey($gym->id, GymMember::class),
            ReportCacheService::getAttendanceTabCountsCacheKey($gym->id, Trainer::class),
            ReportCacheService::getAttendanceTabCountsCacheKey($gym->id, User::class),
        ];

        $this->seedStaleFlexibleCache($keys);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $this->assertCacheForgotten($keys);
    }

    public function test_an_attendance_write_leaves_another_gyms_cache_entries_intact(): void
    {
        $gym = Gym::factory()->create(['id' => 1]);
        $otherGym = Gym::factory()->create(['id' => 10]);
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $ownKeys = $this->attendanceCacheKeys($gym->id);
        $otherKeys = $this->attendanceCacheKeys($otherGym->id);

        $this->seedStaleCacheWithWildcardLookup([...$ownKeys, ...$otherKeys]);

        DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

        $this->assertCacheForgotten($ownKeys);
        $this->assertRedisPatternsRequestedFor($gym->id);
        $this->assertNotContains(
            (string) config('cache.prefix') . ReportCacheService::ATTENDANCE_STATS . $gym->id . '*',
            $this->requestedRedisPatterns
        );

        foreach ($otherKeys as $key) {
            $this->assertSame('stale', Cache::get($key), "Another gym's value {$key} must survive");
            $this->assertSame('stale-metadata', Cache::get(self::FLEXIBLE_METADATA_PREFIX . $key));
        }
    }

    public function test_an_attendance_write_requests_wildcard_lookup_for_each_chart_and_widget_key(): void
    {
        $gym = Gym::factory()->create();
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $keys = $this->attendanceCacheKeys($gym->id);

        $this->seedStaleCacheWithWildcardLookup($keys);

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
        $filterHash = md5((string) json_encode(self::ATTENDANCE_FILTERS));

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
            'widget:attendance_stats:gym:' . $gymId . ':' . md5(User::class),
            ReportCacheService::getAttendanceTabCountsCacheKey($gymId, GymMember::class),
            ReportCacheService::getAttendanceTabCountsCacheKey($gymId, Trainer::class),
            ReportCacheService::getAttendanceTabCountsCacheKey($gymId, User::class),
            ReportCacheService::getStaffAttendanceStatsCacheKey($gymId),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function wildcardPatterns(int $gymId): array
    {
        return [
            ReportCacheService::ATTENDANCE_STATS . $gymId . ':*',
            ReportCacheService::ATTENDANCE_SUMMARY . $gymId . ':*',
            ReportCacheService::HOURLY_DISTRIBUTION . $gymId . ':*',
            'widget:attendance_trend:gym:' . $gymId . ':*',
            'widget:attendance_heatmap:gym:' . $gymId . ':*',
            'widget:attendance_stats:gym:' . $gymId . ':*',
            ReportCacheService::ATTENDANCE_TAB_COUNTS . $gymId . ':*',
        ];
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function seedStaleCacheWithWildcardLookup(array $keys): void
    {
        $this->seedStaleFlexibleCache($keys);
        $this->mockFlexibleCacheLookup($keys, function (string $pattern): void {
            $this->requestedRedisPatterns[] = $pattern;
        });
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
    private function assertCacheForgotten(array $keys): void
    {
        foreach ($keys as $key) {
            $this->assertNull(Cache::get($key), "Cached value {$key} should be invalidated");
            $this->assertNull(Cache::get(self::FLEXIBLE_METADATA_PREFIX . $key), "Flexible metadata for {$key} should be invalidated");
        }
    }
}
