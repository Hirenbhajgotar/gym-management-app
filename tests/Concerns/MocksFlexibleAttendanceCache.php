<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\AttendanceStatus;
use App\Models\Gym;
use App\Models\GymMember;
use Closure;
use Illuminate\Cache\RedisStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Mockery;

/**
 * Shared helpers for attendance cache tests that run on the array store but
 * exercise production's Redis wildcard lookup.
 */
trait MocksFlexibleAttendanceCache
{
    public const ATTENDANCE_FILTERS = [
        'start_date' => '2026-11-01',
        'end_date' => '2026-11-27',
    ];

    public const FLEXIBLE_METADATA_PREFIX = 'illuminate:cache:flexible:created:';

    private mixed $realCacheManager;

    /**
     * @param  array<int, string>  $keys
     */
    private function seedStaleFlexibleCache(array $keys): void
    {
        foreach ($keys as $key) {
            Cache::forever($key, 'stale');
            Cache::forever(self::FLEXIBLE_METADATA_PREFIX . $key, 'stale-metadata');
        }
    }

    /**
     * Mock Redis KEYS with real glob matching over the seeded cache keys while
     * Cache::forget()/get() still delegate to the real array store.
     *
     * @param  array<int, string>  $keys
     * @param  (Closure(string): void)|null  $onKeysLookup
     */
    private function mockFlexibleCacheLookup(array $keys, ?Closure $onKeysLookup = null): void
    {
        $cachePrefix = (string) config('cache.prefix');
        $redisPrefix = (string) config('database.redis.options.prefix');

        $redisConnection = Mockery::mock();
        $redisConnection->shouldReceive('keys')->andReturnUsing(
            function (string $pattern) use ($keys, $cachePrefix, $redisPrefix, $onKeysLookup): array {
                if ($onKeysLookup !== null) {
                    $onKeysLookup($pattern);
                }

                $regex = '/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/';
                $matches = [];

                foreach ($keys as $key) {
                    $prefixedKey = $cachePrefix . $key;

                    if (preg_match($regex, $prefixedKey) === 1) {
                        $matches[] = $redisPrefix . $prefixedKey;
                    }
                }

                return $matches;
            }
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
