---
title: "ADR-0018: Attendance Cache Write-Path Invalidation and Gym-Private Refresh"
status: "Accepted"
date: "2026-11-27"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "attendance", "caching", "realtime", "multitenancy", "filament"]
supersedes: ""
superseded_by: ""
---

# ADR-0018: Attendance Cache Write-Path Invalidation and Gym-Private Refresh

## Status

**Accepted**

## Context

Attendance figures are cached in several places: the attendance reports page (summary and hourly distribution), the reports dashboard (attendance stats and insights), the gym health score, the member and trainer statistics widgets, and the trend and heatmap charts. The trend and heatmap keys were built ad hoc inside their widgets, and the statistics widgets had no cache at all. `ReportCacheService::invalidateAttendanceReports()` cleared only the report keys, so a committed attendance check-in could leave charts and widgets serving old numbers until their TTL expired.

An after-commit observer already exists on `Attendances` (`app/Observers/AttendanceObserver.php`). It invalidates attendance, insight and dashboard caches and broadcasts `AttendanceStatsUpdated` on the gym-private `reports.{gymId}` channel for `created`, `updated` and `deleted` writes. Some surfaces listen on that channel; the "real-time" panel instead polled a public channel with an event nobody broadcast.

Flexible caches (`Cache::flexible()`) store a freshness timestamp under `illuminate:cache:flexible:created:<key>`. Forgetting only the value leaves that metadata behind, so a later read can treat the stale value as freshly written. Production uses Redis, which supports wildcard key lookup; CI and local tests use the array store, which does not.

Constraints carried forward from [ADR-0014](adr-0014-per-gym-permission-cache-lifecycle-and-write-path-invalidation.md) and [ADR-0017](adr-0017-normal-punch-normalization-and-shared-attendance-creator.md): cache lifecycle belongs to write paths, not reads; one gym's users must never see another gym's cached values; all biometric attendance creation flows through one shared creator; a write failure after access is granted fails open and is logged, without a retry or a broadcast. No schema, migration or column changes are part of this decision.

## Decision

- **DEC-001**: Keep the after-commit attendance observer as the single write-path seam. On `created`, `updated` and `deleted`, it invalidates every attendance cache for the written record's gym and broadcasts the existing `AttendanceStatsUpdated` event on `reports.{gymId}`. No new event, channel, listener class or broadcast driver is introduced.
- **DEC-002**: Define every attendance cache key prefix and key builder in `ReportCacheService`: report summary/stats/hourly distribution, insights, health score, the two filter-scoped chart keys, and the attendanceable-type-scoped statistics widget keys. Readers call the builders; the invalidator uses the same prefixes, so readers and invalidators cannot drift apart. The chart keys keep their existing `gym:<id>:<md5(filters)>` shape and TTLs so selected report filters still select the correct series.
- **DEC-003**: Invalidation covers values *and* their `illuminate:cache:flexible:created:` metadata, including the health score on the attendance path, which is also a flexible cache. A write in gym A clears only gym A's keys; exact keys carry the gym id and wildcard patterns are anchored on `gym:<id>:`. Anchor the attendance-stats pattern with a colon (`reports:attendance_stats:gym:<id>:*`) so gym 1 cannot match gym 10. Metadata clearing for the health score is scoped to `invalidateAttendanceReports()`; other callers of `invalidateGymHealthScore()` keep their prior value-only behaviour.
- **DEC-004**: Filter-scoped chart keys are invalidated with wildcard patterns through the existing Redis `KEYS` mechanism. Under the array store used by tests, the wildcard branch is skipped; the feature test mocks the Redis connection and asserts that both the value and the metadata key are reported and forgotten. Production therefore requires Redis for filter-variant invalidation.
- **DEC-005**: The browser refresh contract stays gym-private: surfaces register the existing `echo-private:reports.<gymId>,.AttendanceStatsUpdated` listener, widgets and pages refresh in place, and list tables use a `resetAttendanceTable()` handler that calls `flushCachedTableRecords()` because a plain `$refresh` does not flush cached rows. Refinement: flushing only the cached rows—rather than calling `resetTable()`—keeps the receptionist's active filters, tabs and pagination intact across a check-in. No polling loop is added anywhere; the existing five-second poll on the "real-time" panel is removed when that panel is repointed to the private channel.
- **DEC-006**: Flexible TTLs remain the safety net for interrupted WebSocket connections: report caches keep their current windows, statistics widgets use five minutes stale / fifteen minutes expiry, and the chart TTLs are unchanged. A missed broadcast self-corrects when the cached value expires.

## Consequences

### Positive

- **POS-001**: Every committed attendance write removes all attendance figures for that gym in one place, including every filter variant of the charts and both attendanceable-type statistics.
- **POS-002**: Clearing flexible metadata prevents stale values from being resurrected after the value is forgotten.
- **POS-003**: Tenant isolation is structural: keys and patterns are anchored on the gym id, and a cross-gym regression test asserts that another gym's entries survive.
- **POS-004**: Readers and invalidators share one key definition, so a future key-shape change cannot silently break invalidation.
- **POS-005**: No polling traffic, no new infrastructure and no change to fail-open access-control behaviour.

### Negative

- **NEG-001**: Wildcard invalidation depends on Redis. If production moves to a cache store without pattern lookup, filter-scoped chart keys will need explicit enumeration or a different strategy.
- **NEG-002**: Redis `KEYS` scans the cache keyspace on every attendance write. Patterns are gym-anchored to limit the match set, but very large installations may need `SCAN` instead.
- **NEG-003**: With no polling, a missed broadcast leaves a surface stale until its flexible TTL expires; the short statistics-widget TTL bounds that window.
- **NEG-004**: Every future attendance cache key must be added to the central service *and* to the invalidation list, or it will keep serving stale data after a write.

## Alternatives Considered

### Live queries on every render

- **ALT-001**: **Description**: Drop attendance caching and query the database on every widget and chart render.
- **ALT-002**: **Rejection Reason**: Report dashboards issue several aggregate queries per surface; the cost and the existing caching architecture make this a poor trade-off.

### Read-time cache flushes

- **ALT-003**: **Description**: Flush attendance caches when a dashboard is opened, instead of when a write commits.
- **ALT-004**: **Rejection Reason**: Reads cannot know which gym's data changed, flushes would destroy other tenants' caches, and ADR-0014 already established that writes own cache lifecycle.

### Polling every surface

- **ALT-005**: **Description**: Poll all attendance widgets, charts and tables on short intervals so they eventually agree with the records.
- **ALT-006**: **Rejection Reason**: Generates continuous traffic, conflicts with the no-new-polling constraint, and still serves stale data for one interval.

### A new event or channel

- **ALT-007**: **Description**: Introduce a dedicated attendance cache-invalidation event or a new broadcast channel.
- **ALT-008**: **Rejection Reason**: The existing after-commit observer and gym-private `reports.{gymId}` channel already provide the required contract; duplicating them increases surface area without a benefit.

## Implementation Notes

- **IMP-001**: `ReportCacheService::invalidateAttendanceReports()` is the single invalidation list. The observer extends it with `invalidateInsights()` and `DashboardCacheService::invalidateAttendanceWidgets()`; it does not maintain its own chart or widget key strings.
- **IMP-002**: Chart cache keys are built with `ReportCacheService::getAttendanceTrendCacheKey()` and `getAttendanceHeatmapCacheKey()`; statistics widget keys with `getAttendanceStatsCacheKey()`. The latter hashes the attendanceable type to distinguish member from trainer statistics.
- **IMP-003**: The array store cannot exercise wildcard invalidation, so the feature test mocks `Cache::getStore()` with a `RedisStore` and the `cache` Redis connection's `keys()` results, delegating `forget()` to the real array store.
- **IMP-004**: No migration, schema change or change to the shared biometric attendance creator, its lock or its one-check-in-per-member-per-gym-per-day rule. Failed writes after door release keep failing open and do not broadcast.
- **IMP-005**: ADR-0014 (permission cache) remains unchanged; this decision applies the same write-path ownership principle to attendance caches.
- **IMP-006**: Success criteria: feature tests prove create, update and delete invalidate every gym cache value and its metadata, that wildcard patterns are requested for both charts, and that another gym's entries survive; chart and widget readers use the central key builders.

## References

- **REF-001**: [ADR-0014: Per-Gym Permission Cache Lifecycle and Write-Path Invalidation](adr-0014-per-gym-permission-cache-lifecycle-and-write-path-invalidation.md) — write paths own cache lifecycle; reads never flush other tenants' entries.
- **REF-002**: [ADR-0017: Normal Punch Normalization and Shared Attendance Creator](adr-0017-normal-punch-normalization-and-shared-attendance-creator.md) — attendance creation and fail-open semantics remain authoritative.
- **REF-003**: GitHub issues [#375](https://github.com/Hirenbhajgotar/gym-management-app/issues/375) (spec) and [#376](https://github.com/Hirenbhajgotar/gym-management-app/issues/376) (this slice).
- **REF-004**: `app/Services/ReportCacheService.php`, `app/Observers/AttendanceObserver.php`, `app/Events/Reports/AttendanceStatsUpdated.php`, `app/Filament/Admin/Clusters/Reports/Widgets/AttendanceTrendChart.php`, `app/Filament/Admin/Clusters/Reports/Widgets/AttendanceHeatmapChart.php`.
