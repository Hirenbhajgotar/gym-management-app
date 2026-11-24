---
title: "ADR-0014: Per-Gym Permission Cache Lifecycle and Write-Path Invalidation"
status: "Accepted"
date: "2026-11-20"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "permissions", "rbac", "caching", "multitenancy", "filament"]
supersedes: ""
superseded_by: ""
---

# ADR-0014: Per-Gym Permission Cache Lifecycle and Write-Path Invalidation

## Status

**Accepted**

## Context

The staff panel is entirely RBAC-driven: Filament navigation, resource policies, widgets, and page actions resolve Spatie permissions on nearly every request. `TeamPermissionRegistrar` (app/Permissions/TeamPermissionRegistrar.php) was introduced to avoid loading all 35k+ permissions globally; it keys the Spatie permission cache per gym (`spatie.permission.cache.gym.<gymId>`) and overrides `getPermissionsWithRoles()` to load only the current gym's roles and their permissions (~500).

Despite `config/permission.php` specifying a 24-hour `remember()` cache, the permission map was rebuilt from the database on every web request:

- `TeamsPermission` middleware is registered globally in the `web` group (bootstrap/app.php). On every request it called `$user->forgetCachedPermissions()`.
- Spatie's `HasPermissions::forgetCachedPermissions()` delegates to `PermissionRegistrar::forgetCachedPermissions()`, which executes `$this->cache->forget($this->cacheKey)` — deleting the per-gym key. The misleading "lightweight operation" comment hid this: commit `4907bd38` replaced a direct registrar flush with the user-level call without changing behavior.
- `TeamPermissionRegistrar::setPermissionsTeamId()` also nulled the in-memory `$permissions` collection on every call, even when the team id was unchanged. The middleware, `TenantSet` listener, `BasePermissionsPage::mount()`, services, and jobs call it repeatedly within one request.
- The constructor reassigned `$baseCacheKey` after `parent::__construct()`; because PHP virtual dispatch calls the overridden `initializeCache()` during parent construction, a pre-set team context could produce a doubled key (`...gym.5.gym.6`).

Measured effect: every request issued three database queries (permissions, roles, user roles), defeating the cache entirely. Correctness constraints: no cross-gym permission leakage and no stale permissions after a gym owner edits a manager or receptionist role.

## Decision

Treat the permission cache as tenant-scoped state whose lifecycle is owned by write paths, not by reads:

- **DEC-001**: Remove `$user->forgetCachedPermissions()` from `TeamsPermission` middleware. Switching the team id switches the per-gym cache key; the cached entries of every gym must survive the switch.
- **DEC-002**: Make `TeamPermissionRegistrar::setPermissionsTeamId($id)` idempotent: normalize a `Model` argument to its key, and return early when the id equals `getPermissionsTeamId()`. Only a real team change rotates the cache key and clears the in-memory collection. The parameter stays untyped to remain signature-compatible with the parent.
- **DEC-003**: Capture `$baseCacheKey` once in `initializeCache()`; the constructor must not overwrite it.
- **DEC-004**: Replace `$user->load('roles')` with `$user->unsetRelation('roles')` in the middleware. `HasRoles::roles()` filters by the current team id at query time, so the relation is rebuilt lazily and only when a role check occurs.
- **DEC-005**: Keep invalidation on writes. `BasePermissionsPage::save()` flushes the current gym's key after a permission delta; `SyncPermissionsCommand` flushes the base key plus every per-gym variant. No new write paths were introduced by this decision.
- **DEC-006**: Pin the behavior with regression tests: same-id idempotency, team-switch key/scope, Model argument, no `permissions` query on a warm second request, and gym-owner save reflecting on the next request while another gym's key stays intact.

## Consequences

### Positive

- **POS-001**: Warm requests perform zero `permissions` table queries; the 24-hour cache is actually used.
- **POS-002**: Repeated same-team-id calls no longer discard the loaded permission collection mid-request.
- **POS-003**: Cache keys are stable: exactly one `.gym.<id>` segment, including when a Model instance is passed.
- **POS-004**: Tenant isolation is preserved — switching gyms selects a different cache key; other gyms' entries are never deleted by a read.
- **POS-005**: RBAC edits still take effect on the next request because invalidation remains at the write sites, now covered by a regression test.

### Negative

- **NEG-001**: The per-request flush had been an accidental safety net. Any future write path that mutates a gym's role-permission set must now explicitly flush that gym's key (or call `forgetAllCachedPermissions()`), or it will serve a stale set for up to the cache TTL.
- **NEG-002**: `setPermissionsTeamId()` uses strict `===`; mixed `int`/numeric-string callers cause a redundant key recompute and collection clear (same resulting key, no correctness impact).
- **NEG-003**: Wildcard permission indexes are no longer cleared incidentally by the removed flush. Wildcards are disabled in `config/permission.php`; enabling them later requires clearing the index on team switch.
- **NEG-004**: The two-request cache test shares one registrar instance within a test process, so its zero-query assertion is partly satisfied by in-memory state; cache-key retention is asserted separately and production uses a fresh registrar per request.

## Alternatives Considered

### Minimal middleware fix

- **ALT-001**: **Description**: Remove only the per-request `forgetCachedPermissions()` call; leave the registrar unchanged.
- **ALT-002**: **Rejection Reason**: Does not address repeated same-team-id calls nulling the in-memory collection, nor the base-key corruption. Those paths would keep causing redundant loads within a request.

### Redis permission cache store

- **ALT-003**: **Description**: Switch `permission.cache.store` from the default store to Redis for faster reads.
- **ALT-004**: **Rejection Reason**: Improves read latency but does not fix the root cause (the key being deleted every request) and introduces an infrastructure dependency. Explicitly a non-goal.

### Keep the per-request flush

- **ALT-005**: **Description**: Retain the flush as a freshness safety net and accept the per-request database rebuild.
- **ALT-006**: **Rejection Reason**: The staff panel is RBAC-heavy; three permission queries per request are the performance defect being fixed. Write paths already invalidate correctly, so the safety net is redundant.

## Implementation Notes

- **IMP-001**: `TeamPermissionRegistrar::setPermissionsTeamId()` must keep the parent signature untyped; adding a union type narrows `mixed` and is a fatal override error.
- **IMP-002**: No migration or data backfill is required. Rollout is a code deploy; the per-gym keys rebuild naturally on first read after deploy. Operators do not need to purge caches.
- **IMP-003**: Success criteria: a warm staff-panel request produces no `permissions` table query; gym-owner permission edits are visible on the next request; `tests/Feature/Filament/StaffPanel/CrossTenantTest.php` stays green for team-scoped role checks.
- **IMP-004**: Any new permission write path must flush the affected gym's key under the correct team context, or use `TeamPermissionRegistrar::forgetAllCachedPermissions()` for platform-wide changes.
- **IMP-005**: No Octane/Swoole is present; the design assumes a fresh registrar per PHP-FPM request. Revisit NEG-003 and in-memory staleness before adopting a long-running server.

## References

- **REF-001**: [ADR-0004: Member Archival and Biometric Erasure Lifecycle](adr-0004-member-archival-and-biometric-erasure-lifecycle.md) — establishes strict Spatie team/tenant context scoping.
- **REF-002**: [Design spec: Spatie permission cache](../../superpowers/specs/2026-11-20-spatie-permission-cache-design.md) and [implementation plan](../../superpowers/plans/2026-11-20-spatie-permission-cache.md).
- **REF-003**: `app/Http/Middleware/TeamsPermission.php`, `app/Permissions/TeamPermissionRegistrar.php`, `app/Filament/BasePages/BasePermissionsPage.php`, `app/Console/Commands/SyncPermissionsCommand.php`.
- **REF-004**: Spatie Laravel Permission v6 `PermissionRegistrar::loadPermissions()` / `forgetCachedPermissions()`, `HasRoles::roles()`, `DefaultTeamResolver`.
