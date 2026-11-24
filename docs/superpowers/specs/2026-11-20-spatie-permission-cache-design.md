# Spatie permission cache — design (2026-11-20)

## Intent / why

Every web request rebuilds Spatie's permission map from the database. Root cause:
`app/Http/Middleware/TeamsPermission.php` calls `$user->forgetCachedPermissions()` on
every request (it is registered in `$middleware->web()` in `bootstrap/app.php`). Despite
the "lightweight operation" comment, `HasPermissions::forgetCachedPermissions()` delegates
straight to `PermissionRegistrar::forgetCachedPermissions()`, which executes
`$cache->forget($this->cacheKey)` — deleting the per-gym cache key. Spatie normally
remembers permissions for 24h via `$cache->remember()` (`PermissionRegistrar::loadPermissions()`),
so this defeats the cache on every request. The staff panel is entirely RBAC-driven, so
correctness (no stale / cross-tenant permissions) outranks the performance win.

## Goals

- A request must not query the `permissions` table when the gym's cached set is warm.
- `setPermissionsTeamId()` must be idempotent: repeating the same team id must not
  null the in-memory permission collection or change the cache key.
- Team switch must still change the cache key and load the correct gym's permissions.
- Gym-owner edits to manager/receptionist permissions must be visible on the very next
  request (write-path invalidation stays correct).
- Regression tests cover all of the above.

## Non-goals

- No cache driver change (Redis), no Octane support, no RBAC/naming refactor, no UI change.

## Anti-goals

- Serving another gym's permission set.
- Serving a stale set after a permission edit.
- Replacing the per-request flush with a global "flush everything" on reads.

## Constraints

- No Octane/Swoole in `composer.json` — PHP-FPM, fresh registrar per request.
- `TeamPermissionRegistrar` keys cache per gym (`spatie.permission.cache.gym.<id>`) so
  only the current tenant's ~500 permissions are loaded instead of 35k+.
- `tests/TestCase.php::setUp()` calls `Cache::flush()` — tests start with a cold cache.
- `Spatie\Permission\DefaultTeamResolver` stores `int|string|null` and converts a Model
  to its key; comparison in the idempotency guard must normalize Model → key first.

## Approaches considered

- **A — Minimal:** remove `$user->forgetCachedPermissions()` from the middleware only.
- **B — A + idempotency guard (chosen):** additionally make `setPermissionsTeamId()`
  a no-op when the requested team id equals the current one. Protects the many call
  sites (middleware, `TenantSet` listener, `BasePermissionsPage::mount()`, services,
  jobs) that set the same id repeatedly within one request.
- **C — Redis cache store:** speeds reads but does not fix the root cause; infra change.

## Decided how (builder calls, stated for review)

1. `TeamsPermission::setTeamId()`: drop `$user->forgetCachedPermissions()`; keep
   `setPermissionsTeamId($tenantId)` (required to switch the per-gym cache key). Replace
   `$user->load('roles')` with `$user->unsetRelation('roles')` — `HasRoles::roles()`
   (vendor line 68) filters by the current team id at query time, so the relation is
   refreshed lazily and only when a role check actually happens. Update the misleading
   "lightweight operation" comment.
2. `TeamPermissionRegistrar::setPermissionsTeamId()`: normalize a Model argument to its
   key, then `if ($id === $this->getPermissionsTeamId()) { return; }`. Only on a real
   change: call parent, recompute `cacheKey` (base key when `$id` is null), and null the
   in-memory collection.
3. Minor hardening (mine): capture `$baseCacheKey` once in `initializeCache()` and stop
   overwriting it in the constructor — when a team id is already set at resolve time the
   current constructor produces a doubled suffix (`...gym.5.gym.6`).
4. Write-path invalidation stays as-is: `BasePermissionsPage::save()` flushes the current
   gym's key after a real delta; `SyncPermissionsCommand` flushes all gym variants.
5. Tests:
   - two sequential gym-scoped requests: per-gym cache key present after both, and zero
     queries against the `permissions` table on the second request;
   - idempotency: same id twice does not forget the cache key or reset the collection;
     actual team switch changes the key and loads that gym's permissions only;
   - RBAC regression: gym-owner save of manager/receptionist permissions invalidates the
     current gym's key and the next request sees the new permission; another gym's key
     is untouched;
   - existing staff-panel authorization tests as the safety net.

## What is left to the builder

Implement steps 1–3, add the tests in step 5, run `vendor/bin/pint --dirty --format agent`
and the targeted tests, then the broader staff-panel suite.
