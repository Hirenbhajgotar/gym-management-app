---
title: "ADR-0015: Explicit Per-Panel Dashboard Redirect After Filament Login"
status: "Accepted"
date: "2026-11-21"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "filament", "authentication", "multitenancy", "redirect"]
supersedes: ""
superseded_by: ""
---

# ADR-0015: Explicit Per-Panel Dashboard Redirect After Filament Login

## Status

**Accepted**

## Context

The application runs three Filament 3 panels: `admin`, `staff`, and `super-admin`. The first two are tenanted by `Gym`. In Filament 3.3.48, `LoginResponse::toResponse()` returns `redirect()->intended(Filament::getUrl())`, and `Panel::getUrl()` picks the first item of the first navigation group. In both tenanted panels the first group is CRM, whose first item is Lead Kanban Board, so users landed there after login regardless of the intended destination.

Dashboard visibility is not uniform. `App\Filament\Admin\Pages\Dashboard::canAccess()` allows only `super_admin`, `admin`, and `gym_owner`. `App\Filament\Staff\Pages\Dashboard::shouldRegisterNavigation()` allows only `manager` and `receptionist`. `App\Models\User::canAccessPanel()` admits any user with an active gym into both panels. A navigation-derived URL therefore varies by role and can resolve to a page the user cannot open.

The required behavior is: admin and staff logins reach their panel Dashboard; a pre-login intended deep link still wins; other panels keep their existing destination.

## Decision

- **DEC-001**: Override `Filament\Http\Responses\Auth\Contracts\LoginResponse` in `App\Providers\AppServiceProvider::boot()` with `App\Http\Responses\Auth\DashboardLoginResponse`. Provider boot runs after all `register()` calls, so the override replaces Filament's default binding.
- **DEC-002**: Resolve the dashboard class from the current panel id: `admin` maps to `App\Filament\Admin\Pages\Dashboard`, `staff` maps to `App\Filament\Staff\Pages\Dashboard`. Any other panel keeps `Filament::getUrl()` as its destination.
- **DEC-003**: Take the tenant from `Filament::getTenant()` or `Filament::getUserDefaultTenant()` and pass it to `Dashboard::getUrl(tenant: $tenant)`, so the generated URL carries the correct gym slug.
- **DEC-004**: Before redirecting, call `Dashboard::canAccess()` under the tenant's Spatie team id and restore the previous team id and user `roles` relation afterwards. If access is denied, use the fallback URL. Without this guard, a manager or receptionist who can enter the admin panel would receive a 403 on the Dashboard.
- **DEC-005**: Keep `redirect()->intended(...)` so a URL captured before login still takes precedence over the dashboard default.
- **DEC-006**: Pin the behavior with feature tests for the container binding, both panels, intended-URL precedence, role-gating fallback, real Livewire logins, the tenant slug, and the super-admin fallback.

## Consequences

### Positive

- **POS-001**: Login destination is deterministic for admin and staff and no longer depends on navigation group order or which pages a role registers.
- **POS-002**: Users who can access a panel but not its Dashboard are sent to an accessible page instead of a 403.
- **POS-003**: The dashboard URL includes the active gym slug because the tenant is passed explicitly.
- **POS-004**: Pre-login deep links and all non-tenanted panels keep their existing behavior.

### Negative

- **NEG-001**: The application now owns a copy of the login response contract implementation. A Filament upgrade that changes `LoginResponse` or the contract must be checked against this class.
- **NEG-002**: Panel ids and Dashboard class names are enumerated in code. A new tenanted panel needs a mapping entry and tests before it gets the same behavior.
- **NEG-003**: The access guard relies on `canAccess()` reflecting the real role policy. If the Dashboard becomes universally accessible, the guard becomes a no-op by design.
- **NEG-004**: `intended()` still forwards an absolute session URL without host validation. This is existing Filament behavior, unchanged by this decision.
- **NEG-005**: A scoped PHPStan ignore is needed for the `RedirectResponse|Redirector` return type, because Livewire returns a `Redirector` from `redirect()->intended()` inside a component while `Responsable::toResponse()` is typed to a Symfony response.

## Alternatives Considered

### Make the Dashboard the first navigation item for every role

- **ALT-001**: **Description**: Relax `canAccess()` and `shouldRegisterNavigation()` so the Dashboard is always registered first, then let Filament derive the login URL.
- **ALT-002**: **Rejection Reason**: Changes authorization semantics to fix a navigation side effect. The redirect would remain coupled to navigation order, and role-gated pages could still change the result.

### Custom login page per panel

- **ALT-003**: **Description**: Extend `Filament\Pages\Auth\Login`, override `authenticate()`, and return a panel-specific response.
- **ALT-004**: **Rejection Reason**: Duplicates rate limiting, credential checks, panel access checks, and session regeneration, which must then stay in sync with Filament across three panels.

### Panel `homeUrl()` configuration

- **ALT-005**: **Description**: Set `->homeUrl()` on the admin and staff panels.
- **ALT-006**: **Rejection Reason**: In Filament 3.3.48 the login response calls `Filament::getUrl()`, not `getHomeUrl()`. The setting does not affect post-login redirects.

## Implementation Notes

- **IMP-001**: Bind the contract in `boot()`, not `register()`. Package providers register before application providers in this bootstrap, and boot ordering makes the override reliable.
- **IMP-002**: No migration or data backfill is required. Rollout is a code deploy.
- **IMP-003**: Success criteria: `tests/Feature/Filament/LoginRedirectTest.php` passes with both Livewire login flows, the fallback case, and the tenant slug assertion. Related StaffPanel and LoginActivity suites stay green.
- **IMP-004**: When adding a tenanted panel, extend the panel-id mapping and add a matching test. Do not let an unmapped panel inherit the tenanted dashboard behavior.
- **IMP-005**: The team id and `roles` relation are restored in a `finally` block so the role check cannot leak tenant context into the rest of the request.

## References

- **REF-001**: [Implementation plan](../superpowers/plans/2026-11-21-login-redirect-dashboard.md).
- **REF-002**: `app/Http/Responses/Auth/DashboardLoginResponse.php`, `app/Providers/AppServiceProvider.php`, `tests/Feature/Filament/LoginRedirectTest.php`.
- **REF-003**: Filament 3.3.48 `src/Http/Responses/Auth/LoginResponse.php`, `src/Panel/Concerns/HasRoutes.php`, `src/Pages/Concerns/CanAuthorizeAccess.php`.
- **REF-004**: [ADR-0014: Per-Gym Permission Cache Lifecycle and Write-Path Invalidation](adr-0014-per-gym-permission-cache-lifecycle-and-write-path-invalidation.md), which establishes tenant-scoped Spatie context handling.
