# Testing Patterns

## Core Sections (Required)

### 1) Test Stack and Commands

- Primary test framework: PHPUnit 11 (`phpunit/phpunit: ^11.5.3`) with Laravel test runner (`Illuminate\Foundation\Testing\TestCase`)
- Assertion/mocking tools: PHPUnit built-in assertions, Mockery (`mockery/mockery: ^1.6`), Livewire test utilities (`Livewire::test()`, `Volt::test()`), Laravel Notification and Queue fakes (`Notification::fake()`, `Queue::fake()`).
- Commands:

```bash
# Run all tests (uses test database gym_app_test via phpunit.xml)
docker-compose exec app composer test

# Run a specific biometric test file or filter by suite
docker-compose exec app php artisan test tests/Feature/BiometricEnrollmentSyncTest.php
docker-compose exec app php artisan test tests/Feature/ReconcileBiometricEnrollmentsTest.php
docker-compose exec app php artisan test tests/Unit/Biometrics/AdmsCommandKeyTest.php
docker-compose exec app php artisan test --filter=Biometric

# Safely reset and migrate the test database (gym_app_test) before running
docker-compose exec app composer test:fresh
docker-compose exec app composer test:db:reset

# Focused suite with compact output
docker-compose exec -T app composer test:focus -- tests/Feature/WhatsAppBroadcastChunkJobTest.php

# Focused page-scan subset inside the app container (the full scan is the final gate)
docker-compose exec -T -e PAGE_SCAN_FILTER=QRCodeManager app php artisan test --compact tests/Feature/PageScanSmokeTest.php

# Page scan requires imagick, which the app container has and the host lacks
docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php

# Isolated per-worktree database: first run resets and migrates, reruns reuse a fully migrated schema.
# Worktree runs execute on the Windows host from the worktree; see docs/agents/worktrees.md.
composer test:isolated -- tests/Feature/Path/ToTest.php
TEST_DB_NO_RESET=1 composer test:isolated -- tests/Feature/Path/ToTest.php # force reuse, skip detection

# Local quality gate: Pint, PHPStan configs and guardrail scripts
composer check

# Fast focused gate over changed PHP files only (use while iterating)
composer check:changed
```

On the primary checkout, run PHPUnit through `docker-compose exec -T app …`. The host PHP loads `.env`'s `DB_HOST=db`, which resolves only inside the Docker network, so a host `composer test*` fails with `getaddrinfo for db failed`. Worktrees are the exception and run `composer test:isolated` on the host (see `docs/agents/worktrees.md`).

`composer check` runs repository-wide Pint and PHPStan; on a slow host it can take many minutes. `composer check:changed` runs Pint on every changed PHP file and the import PHPStan config on changed application files only; it is enough for iteration, but `composer check` remains the gate before review or commit.

Boost's `database-schema`, `database-query` and `tinker` tools are launched inside the app container by `opencode.json` (`docker-compose exec -T app php artisan boost:mcp`), so they resolve `DB_HOST=db` correctly. If MCP is unavailable, use `docker-compose exec -T app php artisan tinker --execute="..."` for inspection; starting `php artisan boost:mcp` on the host fails with `getaddrinfo for db failed`.

`tests/Feature/PageScanSmokeTest.php` renders QR pages through `lara-zeus/qr`, which needs `imagick`. The app container installs it and the Windows host does not, so the scan must run in the app container; it fails fast with that instruction on the host. Use `PAGE_SCAN_FILTER` with a label, URL or panel substring (comma-separated for several) for a focused subset; the unfiltered full scan remains the final gate after the last change to page-rendering code. Do not rerun the full scan when later edits touch only tests, docs, config or non-rendering PHP — the green scan after the last page-code change still stands.

**Filament form schema changes:** after changing a Filament resource form schema, run one focused Livewire render test with `--filter` before starting a multi-file batch, for example:

```bash
docker-compose exec -T app php artisan test --compact --filter=draft_templates_are_editable_except_for_their_name tests/Feature/Filament/WhatsAppTemplateEditabilityTest.php
```

Keep the normal focused batch after it.

`tests/Feature/Filament/WhatsAppSetupTest.php` is a skipped legacy suite (removed wizard methods and old step constants); `tests/Feature/Filament/WhatsAppSetupFlowTest.php` retests the current wizard through public bridges, and `tests/Feature/WhatsAppSetup/SetupReadinessTest.php` covers the billing/credits readiness rules. Run these as separate batches against `gym_app_test` — running several DB-heavy test files concurrently causes MySQL `1205 Lock wait timeout` failures.

After PHP or Blade edits in the dev environment, run `bash scripts/opcache-reset.sh` to clear compiled views, rebuild Filament's cache, reset OPcache (`opcache.validate_timestamps=0` in `docker/php/opcache.ini`) and wait for the app to become ready.

#### Browser and manual UI verification

**Playwright specs:** `npx playwright test` runs `playwright-tests/*.spec.ts`. The specs skip unless `PW_BASE_URL`, `PW_ADMIN_EMAIL`, `PW_ADMIN_PASSWORD` and `PW_TENANT_SLUG` are set; CI supplies them from secrets (`.github/workflows/playwright.yml`). For a local run, export those four values against a running app with a seeded tenant. Without credentials, verify scoped styling by rendering the partial in a standalone HTML preview.

**Manual checks:** sign in at `/admin/login` on `APP_URL` (default `http://127.0.0.1:8000`) with a seeded local gym-owner account and gym (`database/seeders/GymOwnerSeeder.php`, or the demo users in `database/seeders/UserRoleAssignmentSeeder.php`); tenant routes use `/admin/<tenant-slug>/...` (for example `/admin/<tenant-slug>/whats-app-templates/<id>/edit`).

- Searchable Filament `Select` inputs lazy-initialise through Choices.js (`x-load`) when they approach the viewport. A full-page screenshot without scrolling may show empty selects; scroll each row or select into view and wait for it to initialise before inspecting or screenshotting.
- If browser navigation reports a timeout waiting for `domcontentloaded` on a slow local page, take a snapshot or evaluate `location.href` before retrying; the page may already be usable.
- Filament stores the theme in `localStorage.theme` (`light`, `dark`, or `system`) and reads it on page load. To check both themes on an already-loaded page, add or remove the `dark` class on `document.documentElement` (or change `localStorage.theme` and reload, or use the panel theme toggle).

### Database safety

`gym_app` is the main database and `gym_app_test` is the test database. Never run `migrate:fresh`, `migrate:fresh --seed`, `migrate:reset`, `db:seed` or `migrate:rollback` without `--env=testing`. Running them against `gym_app` destroys live data.

The composer scripts for reset and fresh runs force `--env=testing` and use the safe command. `composer test` uses `phpunit.xml`'s forced `DB_DATABASE=gym_app_test`. `php artisan migrate:fresh --env=testing` and `app:test-db-fresh --env=testing` are also safe. `app:test-db-fresh --test-database=gym_app_test_<suffix>` accepts only names approved by `App\Support\TestDatabaseName::isSafe()`, which always rejects `gym_app`.

Four checks enforce this: `tests/TestCase.php::setUp()` fails when the resolved database is `gym_app`; `app/Console/Commands/TestDbFresh.php` refuses to run against it; `phpunit.xml` forces `DB_DATABASE=gym_app_test`; and `--env=testing` loads `.env.testing`. The MySQL container creates `gym_app_test` on first boot through `docker/mysql-test-init/01-create-test-db.sh`.

The mental model is simple: `composer test*` and any `--env=testing` command are safe, while a bare `php artisan migrate:fresh` or `db:seed` hits `gym_app`.

### 2) Test Layout

- Test file placement pattern: Organized under `tests/` divided into:
  - `tests/Feature/` (functional workflows, HTTP endpoints, policies, migrations, Filament actions)
  - `tests/Unit/` (isolated domain logic, value objects like `tests/Unit/Biometrics/AdmsCommandKeyTest.php`)
- Naming convention: Test classes end with `Test.php` in PascalCase (e.g. `tests/Feature/BiometricEnrollmentSyncTest.php`, `tests/Feature/EnrollBiometricActionTenantIsolationTest.php`).
- Setup files and where they run:
  - `tests/TestCase.php`: Base setup class configuring environment, bootstrapping database connections, and enforcing test safety assertion (`$this->fail()` if database is `gym_app`).
  - `phpunit.xml`: Declares `<env name="DB_DATABASE" value="gym_app_test" force="true"/>`, `<env name="QUEUE_CONNECTION" value="sync" force="true"/>`, `<env name="CACHE_STORE" value="array"/>`. `tests/TestCase.php` honours `DB_TEST_DATABASE` and `DB_DATABASE_TEST` for isolated runs and routes both through `App\Support\TestDatabaseName::isSafe()`.

### 3) Test Scope Matrix

| Scope | Covered? | Typical target | Notes |
|-------|----------|----------------|-------|
| Unit | Yes | Utility helpers, calculation services, DTOs, Enums, Value Objects (`AdmsCommandKeyTest`, `BiometricTemplateBadgeTest`, `BiometricThrottleConfigTest`) | Fast execution in memory without database dependencies |
| Integration | Yes | API webhooks (Razorpay, WhatsApp), ADMS protocol endpoints, Two-phase Biometric Enrollment (`BiometricEnrollmentSyncTest`), Sibling Fan-out (`BiometricActiveSiblingDeletionTest`), Reconciler Safety Guards (`ReconcileBiometricEnrollmentsTest`), Dead-Letter Breakers (`BiometricDeadLetterReconciliationTest`), Tenant Isolation (`EnrollBiometricActionTenantIsolationTest`), GDPR De-provisioning (`BiometricGdprErasureDurabilityTest`), Migrations (`BackfillHardwareConfirmedAtMigrationTest`) | Uses MySQL `gym_app_test` schema with transaction rollbacks |
| E2E | Partial | Volt single-file components, multi-step gym registration & subscription checkout | Tested via Livewire/Volt component assertions and HTTP simulated requests |

### 4) Mocking and Isolation Strategy

- Main mocking approach:
  - External HTTP Gateways (Meta Graph API, Twilio SDK, Razorpay Client) are mocked via service container binding overrides or Mockery instances.
  - Biometric hardware push requests are verified with HTTP simulated requests posting fixture payloads and device serial/comm-key headers.
  - Asynchronous dispatches are verified using `Queue::fake()` and `Event::fake()`.
- Isolation guarantees:
  - Strict database isolation: Tests execute against `gym_app_test`, or an isolated `gym_app_test_<suffix>` when invoked through `composer test:isolated`. The main `gym_app` database is always rejected.
  - Database transactions (`DatabaseTransactions` or fresh migrations) guarantee zero state leakage across test cases.
  - Multi-tenant query isolation tests verify that users cannot view or mutate records belonging to different `gym_id` tenants (e.g. `EnrollBiometricActionTenantIsolationTest`).
- Common failure mode in tests: Running migrations without `--env=testing` on host systems with non-standard DB environment variables (caught and blocked by `bootstrap/app.php` and `tests/TestCase.php`).
- Fresh factories and explicit per-test state are the default. Prefer a few lines of local setup over a shared helper trait that couples independent suites; shared mutable fixture state hides which test owns the data.
- Tests assert observable behaviour. Reading production source text from a test is rejected by the lint workflow.

### 5) Coverage and Quality Signals

- Coverage tool + threshold: PHPUnit code coverage driver (PCOV / Xdebug); high coverage enforced across core billing, auth, and biometric protocol engines.
- Current reported coverage: Comprehensive feature coverage across `tests/Feature/` covering all key user journeys, edge protocols, reconciler safety guards, and tenant boundaries.
- Known gaps/flaky areas: Real biometric hardware timing and edge hardware firmware quirks are covered using simulated ADMS fixtures rather than physical devices.

### 6) Evidence

- [`phpunit.xml`](file:///c:/xampp/htdocs/projects/gym-app/phpunit.xml)
- [`tests/TestCase.php`](file:///c:/xampp/htdocs/projects/gym-app/tests/TestCase.php)
- [`tests/Feature/BiometricEnrollmentSyncTest.php`](file:///c:/xampp/htdocs/projects/gym-app/tests/Feature/BiometricEnrollmentSyncTest.php)
- [`tests/Feature/ReconcileBiometricEnrollmentsTest.php`](file:///c:/xampp/htdocs/projects/gym-app/tests/Feature/ReconcileBiometricEnrollmentsTest.php)
- [`tests/Feature/Filament/EnrollBiometricActionTenantIsolationTest.php`](file:///c:/xampp/htdocs/projects/gym-app/tests/Feature/Filament/EnrollBiometricActionTenantIsolationTest.php)
- [`tests/Unit/Biometrics/AdmsCommandKeyTest.php`](file:///c:/xampp/htdocs/projects/gym-app/tests/Unit/Biometrics/AdmsCommandKeyTest.php)
- [`bootstrap/app.php#L185-L193`](file:///c:/xampp/htdocs/projects/gym-app/bootstrap/app.php#L185-L193)
- [`AGENTS.md#L1-L40`](file:///c:/xampp/htdocs/projects/gym-app/AGENTS.md#L1-L40)
