# Design: Attendance tab-count cache and live refresh

## Intent

Cache the four tab badge counts on the attendance list pages (today / week / month / all) so they are not recomputed with four `count()` queries on every render, and make them refresh when a new attendance is written. The user also reported that the member attendance resource does not update in real time, while other attendance stats do; the checkout action was confirmed to already be correct and needs no change.

## Goals

- One central, gym-scoped cache key for tab counts, shared by member and trainer list pages.
- Invalidation on every attendance `created` / `updated` / `deleted` through the existing after-commit observer — no new event, channel, or broadcast.
- On the gym-private `AttendanceStatsUpdated` event, tab badges and table rows both refresh without resetting active filters, tabs, or pagination.

## Non-goals / Anti-goals

- No change to the checkout action visibility (line 247 already checks `! $record->check_out_time`).
- No new polling, no new event/channel, no change to the Echo/broadcast setup (reported working elsewhere).
- No schema, migration, or dependency changes.

## Constraints

- Laravel 12 / Filament 3 / Livewire 3, PHP 8.2, strict types.
- ADR-0018: write paths own cache lifecycle; readers never flush other tenants' data. Cache keys and invalidators must live in `ReportCacheService` so they cannot drift.
- Flexible caches need both the value and `illuminate:cache:flexible:created:<key>` forgotten on invalidation.
- Tests use the array store; wildcard invalidation is Redis-only, so exact keys must be enumerated as well.

## Approaches

### Tab-count caching

- **A (chosen): one payload key per gym + attendanceable type.** `attendance:tab_counts:gym:<id>:<md5(type)>` holds all four counts. One reader method on `BaseAttendanceResource` builds it with `Cache::flexible()` and the existing attendance-stats TTL; both list pages consume it. Invalidation adds the two exact type keys plus a gym-anchored wildcard pattern to `invalidateAttendanceReports()`.
- **B:** four separate per-tab keys with wildcard-only invalidation — more keys, Redis-dependent, no benefit.
- **C:** no cache, only query tuning — contradicts the explicit request and ADR-0018.

### Real-time refresh on the list page

- **A (chosen): clear Filament's memoized `cachedTabs` in `resetAttendanceTable()`.** Filament's `HasTabs::getCachedTabs()` memoizes tabs per Livewire component; the existing handler flushes cached table rows but leaves badges frozen for the component's lifetime. Unsetting the property makes `getCachedTabs()` rebuild badges from the freshly invalidated cache on the next render, while preserving filters, sorting, active tab, and pagination.
- **B:** call `resetTable()` instead — loses filters/sorting/pagination and is already rejected by ADR-0018.
- **C:** add a local `$refresh` after create — only fixes the same browser and duplicates the existing broadcast contract.

The header widget already listens on `echo-private:reports.<gymId>,.AttendanceStatsUpdated` with `$refresh`; no change is made there. After implementation, a Livewire test verifies that both tab badges and widget figures follow an attendance write.

## Decisions

- Cache key and TTL stay in `ReportCacheService`; `invalidateAttendanceReports()` is the only invalidation list.
- Counts are scoped by gym id and attendanceable type (member vs trainer), even though `getEloquentQuery()` is already tenant-scoped, so the cache key itself cannot leak across tenants.
- Same flexible TTL as the attendance stats widget: 5 minutes stale / 15 minutes expire.
- Both list pages get the fix; their code is identical.
- Checkout action untouched.

## Left to the builder

- Implement key builder + invalidation entries.
- Add cached count reader and use it in both `getTabs()` methods.
- Clear `cachedTabs` in both `resetAttendanceTable()` handlers.
- Extend invalidation and list-page feature tests; run Pint and the focused test files.
