# Login Redirect to Dashboard Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make admin and staff panel logins land on their Dashboard page instead of `lead-kanban-board`.

**Architecture:** Replace Filament's default `LoginResponse` binding with an app-owned response that resolves an explicit Dashboard URL per panel and wraps it in `redirect()->intended(...)`. This removes the dependency on navigation ordering, which currently makes `CRM → Lead Kanban Board` the first nav item whenever a user's Dashboard page is not registered in navigation.

**Tech Stack:** Laravel 12, Filament 3.3.48, PHPUnit 11, PHP 8.3.

**Spec:** Approved design from conversation (2026-11-21). Short-change design: custom `LoginResponse`, panel-id → Dashboard class mapping, `intended()` preserved, super-admin fallback unchanged.

## Global Constraints

- `declare(strict_types=1);` in every PHP file; explicit return types; constructor property promotion.
- Filament v3 APIs only (`Filament\Http\Responses\Auth\Contracts\LoginResponse`).
- Tests must run against `gym_app_test` only — use composer scripts (`composer test:fresh` / `php artisan test --compact`), never bare `migrate:fresh`.
- No new composer dependencies.
- Run `vendor/bin/pint --dirty --format agent` before finalizing.
- Run `graphify update .` after code changes.

## Review Focus

- Tenant context at login time: `Page::getUrl()` needs a `tenant` parameter for tenanted panels — the response must supply the user's default tenant when Filament has not set one yet.
- Unknown/other panels (super-admin) — must keep existing `Filament::getUrl()` behavior, never throw.
- `intended()` deep links — a user who requested a protected page before login must still be sent there, not forced to dashboard.
- `Dashboard::canAccess()` / `shouldRegisterNavigation()` role gating — redirect must not depend on whether the dashboard appears in navigation.
- Container binding order — our `LoginResponseContract` binding must win over Filament's package binding; verify the resolved class at runtime.

---

### Task 1: Add `DashboardLoginResponse` and bind it

**Files:**
- Create: `app/Http/Responses/Auth/DashboardLoginResponse.php`
- Modify: `app/Providers/AppServiceProvider.php:60-67` (`boot()` — Filament package providers register before app providers, so binding is applied in `boot()`)

**Interfaces:**
- Consumes: `Filament\Facades\Filament`, `Filament\Http\Responses\Auth\Contracts\LoginResponse`, `App\Filament\Admin\Pages\Dashboard`, `App\Filament\Staff\Pages\Dashboard`.
- Produces: `App\Http\Responses\Auth\DashboardLoginResponse::toResponse(Request): RedirectResponse|Redirector`; container binding of `LoginResponseContract` to it.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Filament/LoginRedirectTest.php` with a test asserting the container resolves `DashboardLoginResponse` for `LoginResponseContract`, plus tests that `toResponse()` redirects to the expected Dashboard URL for `admin` and `staff`, that a session `url.intended` wins over the default, and that an unknown panel falls back to `Filament::getUrl()`. Use `Tests\Concerns\ReusesMigratedTestDatabase`, create gym/user via factories, attach user to gym, set permissions team id, and set the current panel with `Filament::setCurrentPanel()`. Expected URLs: `App\Filament\Admin\Pages\Dashboard::getUrl(tenant: $gym)` and `App\Filament\Staff\Pages\Dashboard::getUrl(tenant: $gym)`.

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/Filament/LoginRedirectTest.php`
Expected: FAIL — class `DashboardLoginResponse` does not exist / default binding still resolves Filament's `LoginResponse`.

- [ ] **Step 3: Implement `DashboardLoginResponse`**

Create the class implementing `LoginResponse` with:
- `public function toResponse($request): RedirectResponse | Redirector` returning `redirect()->intended($this->dashboardUrl())`.
- `private function dashboardUrl(): string` using `match (Filament::getCurrentPanel()?->getId())` with `'admin' => AdminDashboard::class`, `'staff' => StaffDashboard::class`, `default => null`.
- When a dashboard class is found: resolve tenant as `Filament::getTenant()` or `Filament::getUserDefaultTenant(Filament::auth()->user())`, then return `$dashboardClass::getUrl(tenant: $tenant)`. If tenant is still null, fall back to `Filament::getUrl() ?? url($panel->getPath())`.
- When no dashboard class: return `Filament::getUrl() ?? url($panel->getPath())`.

Bind in `AppServiceProvider::boot()` (runs after all providers have registered, so it overrides Filament's default):
`$this->app->bind(LoginResponseContract::class, DashboardLoginResponse::class);`

- [ ] **Step 4: Run test to verify it passes**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/Filament/LoginRedirectTest.php`
Expected: PASS.

- [ ] **Step 5: Verify the real login flow via Livewire**

Add a test using `Livewire::test(Filament\Pages\Auth\Login::class)` with valid credentials for the admin panel and assert redirect to the admin Dashboard URL. Confirm it passes.

- [ ] **Step 6: Format, graph, commit**

Run `docker-compose exec -T app vendor/bin/pint --dirty --format agent`, then `graphify update .`, then commit with message `fix: redirect panel logins to dashboard instead of lead kanban board`.
