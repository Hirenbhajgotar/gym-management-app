# Spatie Permission Cache Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Stop the per-gym Spatie permission cache from being deleted on every web request, while keeping gym-owner-managed manager/receptionist RBAC correct and immediately effective.

**Architecture:** Two production edits: (1) make `TeamPermissionRegistrar::setPermissionsTeamId()` idempotent and stop it from corrupting the base cache key; (2) remove `$user->forgetCachedPermissions()` from `TeamsPermission` middleware and make the roles reload lazy. Cache invalidation stays where it belongs — on permission write paths (`BasePermissionsPage::save()`, `SyncPermissionsCommand`) — and is pinned by regression tests.

**Tech Stack:** Laravel 12, PHP 8.2, `spatie/laravel-permission` ^6.20, PHPUnit 11, Livewire 3, Filament 3, array cache in tests.

**Spec:** `docs/superpowers/specs/2026-11-20-spatie-permission-cache-design.md`

## Global Constraints

- `declare(strict_types=1);` and explicit return types in every touched PHP file (AGENTS.md / Laravel Boost).
- `PermissionRegistrar` is bound as a singleton to `TeamPermissionRegistrar` in `app/Providers/AppServiceProvider.php::registerPermissionRegistrar()` — do not change the binding.
- Cache keys: base `spatie.permission.cache`, per-gym `spatie.permission.cache.gym.<gymId>` — never produce a doubled suffix like `...gym.5.gym.6`.
- No Octane/Swoole in `composer.json` — PHP-FPM, fresh registrar per request.
- Tests use `CACHE_STORE=array`, `SESSION_DRIVER=array`, `DB_DATABASE=gym_app_test` (phpunit.xml) and `Tests\Concerns\ReusesMigratedTestDatabase`.
- DB safety: never run destructive commands against `gym_app`. Use `php artisan test --compact <path>` (phpunit.xml forces `gym_app_test`) or the `composer test*` scripts — never bare `migrate:fresh`/`db:seed` (AGENTS.md).
- Run `vendor/bin/pint --dirty --format agent` before finalizing.
- ◪ from supermemory: do not generate product code or commit until the user explicitly invokes execution / authorizes commits. The commit steps below are planned, not pre-approved.

## Review Focus

1. **Warm cache on the second request** — a user browsing two staff pages must not re-query the `permissions` table on the second one → Task 2 two-request test.
2. **Team switch must scope permissions** — gym B's permission must never appear when the context is gym A, and the cache key must change to exactly one gym's key → Task 1 team-switch test.
3. **Repeated same-team-id calls** — middleware, `TenantSet` listener, `BasePermissionsPage::mount()` and services all call `setPermissionsTeamId()`; repeating the same id must not null the loaded collection → Task 1 idempotency test.
4. **Gym-owner permission edit must take effect immediately** — after saving manager/receptionist permissions the current gym's cache key is flushed and the next request sees the new permission; another gym's key is untouched → Task 3 regression test.
5. **Role checks stay team-scoped after switching tenants** — replacing `$user->load('roles')` with `$user->unsetRelation('roles')` must not break `hasRole()`/`can()` under a new tenant → existing `tests/Feature/Filament/StaffPanel/CrossTenantTest.php` tests, run in Task 2 verification.

---

### Task 1: Idempotent, stable-key permission registrar

**Files:**
- Modify: `app/Permissions/TeamPermissionRegistrar.php` (constructor lines 22–27, `setPermissionsTeamId()` lines 31–40)
- Test: `tests/Feature/TeamPermissionRegistrarCacheTest.php`

**Interfaces:**
- Consumes: `Spatie\Permission\PermissionRegistrar::getPermissionsTeamId(): int|string|null`; `PermissionRegistrar::$cacheKey` is public (vendor line 42); `PermissionRegistrar::$permissions` is protected (vendor line 27) — read it with `ReflectionProperty` (or `Closure::bind`), not a new accessor.
- Produces: `TeamPermissionRegistrar::setPermissionsTeamId($id): void` — keep the parameter **untyped** to match the parent signature (adding a union type would narrow `mixed` and be a fatal override error). Accepted values remain `int|string|Model|null`. It is a no-op when the normalized id equals the current one; otherwise it calls parent, sets `cacheKey` to `spatie.permission.cache.gym.<id>` (base key when `$id` is null) and nulls the in-memory collection.

- [ ] **Step 1: Write the two failing tests in `tests/Feature/TeamPermissionRegistrarCacheTest.php`**

  `test_setting_the_same_team_id_twice_keeps_the_loaded_permission_collection()`: create a `Gym` and a `Role` with that `gym_id`; `setPermissionsTeamId($gym->id)`; call `$registrar->getPermissions()` to warm the collection; capture the protected `$permissions` value via reflection; call `$registrar->setPermissionsTeamId($gym->id)` again; assert `assertSame($before, $after)` and that `$registrar->getCacheStore()->get("spatie.permission.cache.gym.{$gym->id}")` is still non-null.

  `test_switching_team_id_changes_cache_key_and_scopes_permissions()`: create gyms A and B, each with its own role and a single distinct permission; with A set call `getPermissions()` and assert A's permission is present and B's absent; then `setPermissionsTeamId($gymB->id)` and assert `$registrar->cacheKey === "spatie.permission.cache.gym.{$gymB->id}"`, that `getPermissions()` now contains B's permission and not A's, and that the string contains no second `.gym.` segment.

- [ ] **Step 2: Run the tests to verify they fail**

  Run: `php artisan test --compact tests/Feature/TeamPermissionRegistrarCacheTest.php`
  Expected: FAIL — the same-id call nulls the collection, and/or the cache key shows a doubled suffix.

- [ ] **Step 3: Implement the registrar change**

  In `app/Permissions/TeamPermissionRegistrar.php`:
  - Remove the `$this->baseCacheKey = $this->cacheKey;` line from `__construct()` — `initializeCache()` already captures the base key, and reassigning it after parent construction turns a pre-set team context into `...gym.5.gym.6`.
  - Add `use Illuminate\Database\Eloquent\Model;`.
  - Rewrite `setPermissionsTeamId($id): void` as: normalize `$id instanceof Model ? $id->getKey() : $id`; `if ($id === $this->getPermissionsTeamId()) { return; }`; then `parent::setPermissionsTeamId($id)`; set `$this->cacheKey = $id ? "{$this->baseCacheKey}.gym.{$id}" : $this->baseCacheKey`; set `$this->permissions = null`.
  - Do not call `forgetCachedPermissions()` — switching key is enough; the per-gym cache entries for other gyms must survive.

- [ ] **Step 4: Run the tests to verify they pass**

  Run: `php artisan test --compact tests/Feature/TeamPermissionRegistrarCacheTest.php`
  Expected: PASS (all three tests in the file, including the existing `forget_all_cached_permissions` test).

- [ ] **Step 5: Commit** (only with explicit user authorization)

  ```bash
  git add app/Permissions/TeamPermissionRegistrar.php tests/Feature/TeamPermissionRegistrarCacheTest.php
  git commit -m "fix(permissions): make team id switch idempotent and stabilize per-gym cache key"
  ```

### Task 2: Stop the per-request cache flush in middleware

**Files:**
- Modify: `app/Http/Middleware/TeamsPermission.php` (`setTeamId()`, lines 47–59)
- Test: `tests/Feature/Filament/StaffPanel/TeamsPermissionCacheTest.php` (new; extend `StaffPanelTestCase`)

**Interfaces:**
- Consumes: Task 1's idempotent `setPermissionsTeamId()`; `StaffPanelTestCase::$managerUser`, `::grantPermission(User, string): Permission`, `::actAsManager(): self`, `::getStaffUrl(string): string`.
- Produces: `TeamsPermission::handle()` still sets the team id from tenant/session/route slug, but never forgets the per-gym cache key.

- [ ] **Step 1: Write the failing test**

  `test_second_tenant_request_reuses_the_cached_permission_set()`: in the new file, `grantPermission($this->managerUser, 'view_any_gym_member')`, then `actAsManager()`. First `$this->get($this->getStaffUrl('gym-members'))->assertSuccessful()`; assert the per-gym key in `resolve(PermissionRegistrar::class)->getCacheStore()` is non-null. Register `DB::listen` into a by-reference array that collects SQL using ``str_contains($sql, 'from `permissions`')``. Make a second `$this->get($this->getStaffUrl('gym-members'))->assertSuccessful()`. Assert the collected array is empty and the per-gym cache key is still non-null. Do not call `switchToGym()` from `CrossTenantTest` — that helper explicitly flushes the cache.

- [ ] **Step 2: Run the test to verify it fails**

  Run: `php artisan test --compact tests/Feature/Filament/StaffPanel/TeamsPermissionCacheTest.php`
  Expected: FAIL — the second request re-queries `permissions` and the cache key is null after the middleware flushes it.

- [ ] **Step 3: Implement the middleware change**

  In `app/Http/Middleware/TeamsPermission.php::setTeamId()`: delete `$user->forgetCachedPermissions()` and its misleading "lightweight operation" comment; replace `$user->load('roles')` with `$user->unsetRelation('roles')` and update the comment to say `HasRoles::roles()` filters by the current team id at query time, so the relation is refreshed lazily. Keep `Session::put('permission_team_id', ...)` and `setPermissionsTeamId($tenantId)` unchanged.

- [ ] **Step 4: Run the targeted tests and the tenant safety net**

  Run: `php artisan test --compact tests/Feature/Filament/StaffPanel/TeamsPermissionCacheTest.php`
  Expected: PASS.
  Run: `php artisan test --compact tests/Feature/Filament/StaffPanel/CrossTenantTest.php`
  Expected: PASS — `role_check_uses_correct_team_context`, `switching_gym_id_reloads_permissions`, and `permission_cache_is_cleared_on_tenant_change` must stay green.

- [ ] **Step 5: Commit** (only with explicit user authorization)

  ```bash
  git add app/Http/Middleware/TeamsPermission.php tests/Feature/Filament/StaffPanel/TeamsPermissionCacheTest.php
  git commit -m "perf(permissions): stop flushing per-gym cache on every web request"
  ```

### Task 3: RBAC regression guard for gym-owner staff permission edits

**Files:**
- Test: `tests/Feature/Permissions/AutoDiscoverPermissionsTest.php` (add one test method; mirror the existing `save_permissions_persists_to_database()` setup for `ManagerPermissionsPage`)

**Interfaces:**
- Consumes: `PermissionsTestCase::$gym`, `::$gymId`, `::$gymOwner`; `PermissionDiscoveryService::getDiscoveredResourcesForRole(DefaultRole): array`; `BasePermissionsPage::save()` write-path flush at `app/Filament/BasePages/BasePermissionsPage.php:492`.
- Produces: no production interface change — this task only locks the invariant that a staff permission save flushes exactly the current gym's cache key.

- [ ] **Step 1: Write the failing/ guarding test**

  `test_gym_owner_permission_save_invalidates_only_the_current_gym_cache()`: create a manager `User`, `setPermissionsTeamId($this->gymId)`, assign the `manager` role for this gym and attach the gym pivot (active). Warm the cache with `resolve(PermissionRegistrar::class)->getPermissions()` and assert the current gym key is non-null. Seed a sentinel into another gym's key in the same store. Pick a discovered manager permission name as in the existing save test, ensure its `Permission` row exists, then `Livewire::test(ManagerPermissionsPage::class)->set('data', ...)->call('save')`. Assert: the current gym key is now null; the other gym's sentinel is still non-null; and `$managerUser->fresh()->can($permissionName)` is true **without any manual `forgetCachedPermissions()` call after the save**.

- [ ] **Step 2: Run the test to confirm the invariant**

  Run: `php artisan test --compact tests/Feature/Permissions/AutoDiscoverPermissionsTest.php`
  Expected: PASS — this is a regression guard, so it should pass once Task 2 is in place; if it fails, the write-path flush at `BasePermissionsPage.php:492` is broken and must be fixed before continuing.

- [ ] **Step 3: Final verification**

  Run: `vendor/bin/pint --dirty --format agent`, then `php artisan test --compact tests/Feature/Permissions/ tests/Feature/TeamPermissionRegistrarCacheTest.php tests/Feature/Filament/StaffPanel/`
  Expected: PASS, no Pint changes left to stage. Ask the user before running the entire suite.

- [ ] **Step 4: Commit** (only with explicit user authorization)

  ```bash
  git add tests/Feature/Permissions/AutoDiscoverPermissionsTest.php
  git commit -m "test(permissions): guard gym-owner staff permission cache invalidation"
  ```
