# Attendance Tab-Count Cache and Live Refresh Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cache the four attendance list tab badge counts in one gym/type-scoped key, invalidate them on every attendance write through the existing observer, and make badges recompute on the gym-private refresh event without losing filters or pagination.

**Architecture:** `ReportCacheService` owns the new key and its invalidation entries; `BaseAttendanceResource` exposes one cached count reader used by both list pages; each list page's existing `resetAttendanceTable()` event handler additionally unsets Filament's memoized `cachedTabs` so badges are rebuilt from the freshly invalidated cache. No new event, channel, polling, dependency, or migration.

**Tech Stack:** Laravel 12, PHP 8.2, Filament 3, Livewire 3, PHPUnit 11, `Cache::flexible()` with Redis in production / array store in tests.

**Spec:** `docs/superpowers/specs/2026-11-27-attendance-tab-count-cache-and-live-refresh-design.md`

## Global Constraints

- PHP 8.2 with `declare(strict_types=1);`, explicit return types, constructor property promotion where relevant; Laravel Pint preset, single quotes, 4-space indent.
- Cache key definitions and invalidation lists live only in `app/Services/ReportCacheService.php` (ADR-0018). Readers must not invent key strings.
- Flexible cache invalidation must forget both the value and `illuminate:cache:flexible:created:<key>`.
- Tenant isolation: keys and exact lookups are anchored on `gym:<id>:` and the attendanceable type; a write in gym A must not remove gym B's entries.
- Tests use `gym_app_test`. Never run `migrate:fresh`, `db:seed`, or rollback against `gym_app`. Use the commands given in each step.
- Leave all changes uncommitted. Ask for explicit authorization before any commit, merge, or push.
- Do not change the Check-Out action visibility (already correct), the broadcast setup, the event, or the channel.
- No new dependencies or documentation files beyond the approved spec/plan.

## Review Focus

- **Frozen date / day boundary:** today/week/month badges must use `Date::today()` / `Date::now()` consistently — pinned by Task 2's `test_tab_badges_read_from_the_central_cache_and_refresh_after_a_write`, which freezes time and uses explicit `created_at`.
- **Cross-tenant isolation:** an attendance write in gym A must leave gym B's tab-count value and flexible metadata intact — pinned by Task 1's extension of `test_an_attendance_write_leaves_another_gyms_cache_entries_intact()`.
- **Array store (CI) without Redis `KEYS`:** exact tab-count keys and their flexible metadata must still be forgotten — pinned by Task 1's `test_tab_count_keys_are_forgotten_on_the_array_store`.
- **Preserved UI state on refresh:** clearing memoized tabs must not reset active tab, filters, sorting, or pagination — pinned by Task 2's extension of `test_member_attendance_list_keeps_filters_and_pagination_when_refreshed`.
- **Widget follows the same event:** the member stats widget still refreshes on the same broadcast after the list-page change — pinned by Task 3 running `MemberAttendanceStatsTest`.

---

### Task 1: Central tab-count key and write-path invalidation

**Files:**
- Modify: `app/Services/ReportCacheService.php` (constants near lines 108-124; key builders near lines 126-165; `invalidateAttendanceReports()` lines 231-247)
- Test: `tests/Feature/AttendanceCacheInvalidationTest.php` (helpers lines 155-186; array-store test near lines 90-104)

**Interfaces:**
- Consumes: nothing new.
- Produces: `ReportCacheService::ATTENDANCE_TAB_COUNTS` (string prefix `attendance:tab_counts:gym:`), `ReportCacheService::getAttendanceTabCountsCacheKey(?int $gymId, string $attendanceableType): string` returning `<prefix><gymId>:<md5(type)>`. Existing TTL builder `getAttendanceStatsCacheTtl()` is reused unchanged.

- [ ] **Step 1: Add failing assertions to the existing invalidation test**

In `tests/Feature/AttendanceCacheInvalidationTest.php`:
1. Add to the array returned by `attendanceCacheKeys(int $gymId)`:
```php
ReportCacheService::getAttendanceTabCountsCacheKey($gymId, GymMember::class),
ReportCacheService::getAttendanceTabCountsCacheKey($gymId, Trainer::class),
```
2. Add to the array returned by `wildcardPatterns(int $gymId)`:
```php
ReportCacheService::ATTENDANCE_TAB_COUNTS . $gymId . ':*',
```
3. Add this test method next to `test_statistics_widget_keys_are_forgotten_on_the_array_store()`:
```php
public function test_tab_count_keys_are_forgotten_on_the_array_store(): void
{
    $gym = Gym::factory()->create();
    $member = GymMember::factory()->create(['gym_id' => $gym->id]);
    $keys = [
        ReportCacheService::getAttendanceTabCountsCacheKey($gym->id, GymMember::class),
        ReportCacheService::getAttendanceTabCountsCacheKey($gym->id, Trainer::class),
    ];

    $this->seedStaleFlexibleCache($keys);

    DB::transaction(fn () => Attendances::query()->create($this->attendanceAttributes($gym, $member)));

    $this->assertCacheForgotten($keys);
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `docker-compose exec app php artisan test --compact tests/Feature/AttendanceCacheInvalidationTest.php`
Expected: FAIL — `ReportCacheService::ATTENDANCE_TAB_COUNTS` and `getAttendanceTabCountsCacheKey()` do not exist.

- [ ] **Step 3: Implement the key and invalidation in `ReportCacheService`**

1. Add `public const ATTENDANCE_TAB_COUNTS = 'attendance:tab_counts:gym:';` after `WIDGET_ATTENDANCE_STATS`.
2. Add the builder immediately after `getAttendanceStatsCacheKey()`:
```php
public static function getAttendanceTabCountsCacheKey(?int $gymId, string $attendanceableType): string
```
Body returns `self::ATTENDANCE_TAB_COUNTS . $gymId . ':' . md5($attendanceableType)`.
3. In `invalidateAttendanceReports()`, add to `$patterns` the wildcard `self::ATTENDANCE_TAB_COUNTS . $gymId . ':*'` and the two exact keys `getAttendanceTabCountsCacheKey($gymId, GymMember::class)` and `getAttendanceTabCountsCacheKey($gymId, Trainer::class)`. Exact keys are required because the array store skips the wildcard branch.

- [ ] **Step 4: Run the test to verify it passes**

Run: `docker-compose exec app php artisan test --compact tests/Feature/AttendanceCacheInvalidationTest.php`
Expected: PASS (all tests in the file, including the cross-gym test now covering the new keys).

- [ ] **Step 5: Leave changes uncommitted**

Run: `git diff --stat`
Expected: only `app/Services/ReportCacheService.php` and `tests/Feature/AttendanceCacheInvalidationTest.php`. Do not commit.

---

### Task 2: Cached tab counts and badge refresh on both list pages

**Files:**
- Modify: `app/Filament/BaseResources/BaseAttendanceResource.php` (imports lines 5-25; new public method)
- Modify: `app/Filament/Admin/Clusters/Attendances/Resources/GymMemberAttendanceResource/Pages/ListGymMemberAttendances.php` (lines 45-68)
- Modify: `app/Filament/Admin/Clusters/Attendances/Resources/TrainerAttendanceResource/Pages/ListTrainerAttendances.php` (lines 45-69)
- Test: `tests/Feature/Filament/Admin/Clusters/Attendances/AttendanceListTableRealtimeTest.php` (imports lines 7-20; tests lines 103-147; helper near lines 149-166)

**Interfaces:**
- Consumes: `ReportCacheService::getAttendanceTabCountsCacheKey()`, `ReportCacheService::getAttendanceStatsCacheTtl()` from Task 1.
- Produces: `BaseAttendanceResource::getCachedTabCounts(): array` with shape `['today' => int, 'week' => int, 'month' => int, 'all' => int]`; both list pages call it statically as `$resource::getCachedTabCounts()`.

- [ ] **Step 1: Add failing tests to `AttendanceListTableRealtimeTest`**

1. Add imports: `use App\Services\ReportCacheService;`, `use Illuminate\Support\Facades\Cache;`, `use Illuminate\Support\Facades\Date;`.
2. Add the two test methods below and the private helpers after `createAttendance()`:
```php
public function test_tab_badges_read_from_the_central_cache_and_refresh_after_a_write(): void
{
    Date::setTestNow('2026-11-27 12:00:00');

    $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
    $this->createAttendanceWithCreatedAt($member, '2026-11-27 09:00:00');
    $this->createAttendanceWithCreatedAt($member, '2026-11-19 09:00:00');

    $key = ReportCacheService::getAttendanceTabCountsCacheKey($this->gym->id, GymMember::class);
    $this->seedTabCountsCache($key, ['today' => 99, 'week' => 99, 'month' => 99, 'all' => 99]);

    $component = Livewire::test(ListGymMemberAttendances::class);
    $this->assertSame([99, 99, 99, 99], $this->badges($component->instance()));

    $this->createAttendanceWithCreatedAt($member, '2026-11-27 10:00:00');

    $this->assertFalse(Cache::has($key));
    $this->assertSame([99, 99, 99, 99], $this->badges($component->instance()));

    $component->call('resetAttendanceTable');

    $this->assertSame([2, 2, 3, 3], $this->badges($component->instance()));
}

public function test_trainer_tab_badges_use_their_own_key_and_refresh(): void
{
    Date::setTestNow('2026-11-27 12:00:00');

    $trainer = Trainer::factory()->create(['gym_id' => $this->gym->id]);
    $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 09:00:00');

    $key = ReportCacheService::getAttendanceTabCountsCacheKey($this->gym->id, Trainer::class);
    $this->seedTabCountsCache($key, ['today' => 99, 'week' => 99, 'month' => 99, 'all' => 99]);

    $component = Livewire::test(ListTrainerAttendances::class);
    $this->assertSame([99, 99, 99, 99], $this->badges($component->instance()));

    $this->createAttendanceWithCreatedAt($trainer, '2026-11-27 10:00:00');
    $component->call('resetAttendanceTable');

    $this->assertSame([2, 2, 2, 2], $this->badges($component->instance()));
}
```
Helpers (same class):
```php
private function createAttendanceWithCreatedAt(GymMember|Trainer $attendanceable, string $createdAt): Attendances
{
    return $attendanceable->attendances()->create([
        'gym_id' => $this->gym->id,
        'check_in_time' => Date::parse($createdAt),
        'created_at' => Date::parse($createdAt),
        'status' => AttendanceStatus::Present,
    ]);
}

/**
 * @param  array<string, int>  $counts
 */
private function seedTabCountsCache(string $key, array $counts): void
{
    Cache::put($key, $counts, now()->addMinutes(15));
    Cache::put("illuminate:cache:flexible:created:{$key}", now()->getTimestamp(), now()->addMinutes(15));
}

/**
 * @return array<int, int|float|string|null>
 */
private function badges(object $component): array
{
    return array_map(
        fn ($tab) => $tab->getBadge(),
        array_values($component->getCachedTabs())
    );
}
```
3. In `test_member_attendance_list_keeps_filters_and_pagination_when_refreshed()`, add `->set('activeTab', 'all')` before the first `assertSet` in the Livewire chain and `->assertSet('activeTab', 'all')` after `->call('resetAttendanceTable')`.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `docker-compose exec app php artisan test --compact tests/Feature/Filament/Admin/Clusters/Attendances/AttendanceListTableRealtimeTest.php`
Expected: FAIL — `getCachedTabCounts()` missing; seeded badge values stay 99 after `resetAttendanceTable()`.

- [ ] **Step 3: Add the cached reader to `BaseAttendanceResource`**

Add imports `App\Services\ReportCacheService`, `Illuminate\Support\Facades\Cache`, `Illuminate\Support\Facades\Date`. Add this public static method with PHPDoc shape `array{today: int, week: int, month: int, all: int}`:
```php
public static function getCachedTabCounts(): array
```
Body: resolve `$gymId = (int) Filament::getTenant()?->id;`, then `Cache::flexible(ReportCacheService::getAttendanceTabCountsCacheKey($gymId, static::getAttendanceableType()), ReportCacheService::getAttendanceStatsCacheTtl(), ...)`. The callback returns the four counts by reusing the existing expressions from `getTabs()` verbatim (`whereDate('created_at', Date::today())`, `whereBetween(... startOfWeek(), endOfWeek())`, `whereBetween(... startOfMonth(), endOfMonth())`, and no filter), each on `static::getEloquentQuery()->where('gym_id', $gymId)` so the query matches the cache key. Keys in the returned array: `today`, `week`, `month`, `all`.

- [ ] **Step 4: Use the reader in both list pages**

In each of `ListGymMemberAttendances::getTabs()` and `ListTrainerAttendances::getTabs()`:
1. Replace `$resource = static::getResource();` with `$resource = static::getResource(); $counts = $resource::getCachedTabCounts();`.
2. Keep all four `modifyQueryUsing()` closures unchanged; replace each `->badge($resource::getEloquentQuery()...)` with `->badge($counts['today'])`, `->badge($counts['week'])`, `->badge($counts['month'])`, `->badge($counts['all'])` respectively.

- [ ] **Step 5: Clear memoized tabs on the refresh event**

In both `resetAttendanceTable()` methods, after `$this->flushCachedTableRecords();`, add `unset($this->cachedTabs);`. Do not replace `flushCachedTableRecords()` with `resetTable()`; filters, pagination, and active tab must survive.

- [ ] **Step 6: Run the tests to verify they pass**

Run: `docker-compose exec app php artisan test --compact tests/Feature/Filament/Admin/Clusters/Attendances/AttendanceListTableRealtimeTest.php`
Expected: PASS, including the preserved `activeTab` assertion.

- [ ] **Step 7: Leave changes uncommitted**

Run: `git diff --stat`
Expected: only the four files listed under Files. Do not commit.

---

### Task 3: Formatting and full focused verification

**Files:** none (verification only).

**Interfaces:**
- Consumes: everything from Tasks 1-2.
- Produces: no new API.

- [ ] **Step 1: Format the changed PHP files**

Run: `docker-compose exec app vendor/bin/pint --dirty --format agent`
Expected: no formatting errors reported for the changed files.

- [ ] **Step 2: Run all attendance-focused tests**

Run: `docker-compose exec app php artisan test --compact tests/Feature/AttendanceCacheInvalidationTest.php tests/Feature/Filament/Admin/Clusters/Attendances/AttendanceListTableRealtimeTest.php tests/Feature/Filament/MemberAttendanceStatsTest.php`
Expected: PASS, including `test_an_attendance_write_invalidates_both_widgets_for_that_gym_and_refresh_follows` (the widget path is unchanged but must still work with the new cache entries).

- [ ] **Step 3: Confirm the final diff and stop**

Run: `git status --short`
Expected: only the approved design doc, this plan, and the six files changed in Tasks 1-2. Leave everything uncommitted and report the result; ask before committing.

## Self-Review

- Spec coverage: central key/builder (Task 1), invalidation on write (Task 1), both list pages (Task 2), badge refresh without state loss (Task 2), no checkout/broadcast changes (Global Constraints), widget verified unchanged (Task 3).
- Type consistency: `getAttendanceTabCountsCacheKey(?int, string): string`, `getCachedTabCounts(): array` with the `today/week/month/all` shape used identically by both pages and tests.
- No step contains a commit command; commits require explicit authorization per AGENTS.md.
