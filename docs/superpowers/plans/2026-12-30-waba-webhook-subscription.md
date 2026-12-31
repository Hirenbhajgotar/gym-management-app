# WABA Webhook App Subscription Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Automatically subscribe every Meta WABA to the Fluxfitness app via `POST /{waba_id}/subscribed_apps`, persist `webhook_subscribed_at` on `whatsapp_accounts`, expose subscription health in `whatsapp:webhook-health --meta`, provide an opt-in `whatsapp:subscribe-wabas` backfill command, and warn tenants with a reusable contact-support CTA Blade component on WhatsApp Dashboard, Broadcast, and Message Activity pages when their WABA is not yet subscribed.

**Architecture:** `MetaWabaService` gains two Graph API helpers (`isWabaSubscribedToApp` and `subscribeWabaToApp`) and invokes subscription non-blockingly *outside* `DB::transaction()` during manual and embedded signup onboarding, persisting `webhook_subscribed_at`. `MetaWebhookDiagnostics` checks the live subscription read-only, `SubscribeWhatsAppWabasCommand` safely backfills existing accounts under `--execute`, and a single reusable anonymous Blade component (`<x-whatsapp.webhook-banner />`) renders the warning CTA banner from the DB `webhook_subscribed_at` column with zero API calls on page load.

**Tech Stack:** Laravel 12, PHP 8.2 (`declare(strict_types=1);`), Filament v3, Livewire v3, PHPUnit 11, Laravel Pint, PHPStan/Larastan.

**Spec:** [2026-12-30-waba-webhook-subscription-design.md](../specs/2026-12-30-waba-webhook-subscription-design.md)

## Global Constraints

- Follow `AGENTS.md`: `declare(strict_types=1);`, explicit return types, constructor property promotion, single quotes, 4-space indentation.
- Never run destructive commands against `gym_app`; tests target `gym_app_test` via `docker-compose exec -T app composer test:focus -- <path>`.
- Never log access tokens, raw phone numbers, or unmasked WABA IDs; sanitize errors with `WhatsAppSanitizer`.
- External Meta HTTP calls during onboarding MUST run outside `DB::transaction()` and MUST NOT roll back the WABA connection on failure.
- Tenant Filament pages MUST NOT call Meta Graph API on render; banner visibility reads only `whatsapp_accounts.webhook_subscribed_at`.
- Filament Blade partials MUST obey `docs/codebase/FILAMENT_STYLING.md` (scoped `<style>` with `.dark` rules, no absent Tailwind utilities, no `viteTheme`, keep `<x-filament-panels::page>` as the single Livewire root).
- After modifying page-rendering code, run `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php` once as the final verification step.
- Do not commit, merge, or push without explicit user authorization.

## Review Focus

1. **Another Meta app subscribed instead of Fluxfitness:** `GET /{waba_id}/subscribed_apps` returns `[{"whatsapp_business_api_data": {"id": "999999"}}]` while `config('services.meta.app_id')` is `'847710218291131'` — must report `subscribed: false` / `NOT SUBSCRIBED`, not a false positive.
2. **Non-blocking onboarding failure:** When `POST /{waba_id}/subscribed_apps` returns HTTP 403/500 or throws during `connectManualWaba()` or `completeEmbeddedSignup()`, the `WhatsAppAccount` and phone number MUST stay saved with `webhook_subscribed_at = null`, and the return array must carry `webhook_subscribed => false` and `webhook_warning`.
3. **Read-only diagnostics:** `MetaWebhookDiagnostics::describe()` MUST NOT mutate `whatsapp_accounts.webhook_subscribed_at` even when Meta returns `SUBSCRIBED`.
4. **Report-only backfill safety:** Running `php artisan whatsapp:subscribe-wabas` without `--execute` MUST issue zero `POST` requests and make zero DB writes.
5. **Banner scoping & query safety:** Twilio accounts, gyms without a `WhatsAppAccount`, WABA accounts without `waba_id`, and WABA accounts with `webhook_subscribed_at` set MUST NOT display the warning banner, and rendering WhatsApp Dashboard / Broadcast / Message Activity MUST make zero HTTP calls to Meta.

---

### File Structure

| File | Responsibility |
|---|---|
| `database/migrations/2026_12_30_000001_add_webhook_subscribed_at_to_whatsapp_accounts_table.php` | Create: add nullable `webhook_subscribed_at` timestamp column |
| `app/Models/WhatsAppAccount.php` | Modify: fillable, cast, `isWebhookSubscribed(): bool` helper |
| `app/Services/Meta/MetaWabaService.php` | Modify: `isWabaSubscribedToApp()`, `subscribeWabaToApp()`, call after commit in `connectManualWaba()` and `completeEmbeddedSignup()` |
| `app/Services/Meta/MetaWebhookDiagnostics.php` | Modify: read-only `META WABA SUBSCRIPTION` row in `describe()` |
| `app/Console/Commands/SubscribeWhatsAppWabasCommand.php` | Create: opt-in `whatsapp:subscribe-wabas` backfill command |
| `resources/views/components/whatsapp/webhook-banner.blade.php` | Create: reusable anonymous Blade component `<x-whatsapp.webhook-banner />` with scoped dark/light CSS |
| `resources/views/filament/tenant/pages/whatsapp-dashboard.blade.php` | Modify: render `<x-whatsapp.webhook-banner :account="$this->whatsappAccount" />` inside `<x-filament-panels::page>` |
| `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` | Modify: show warning banner `Placeholder` rendering the component when unsubscribed |
| `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource/Pages/ListWhatsAppBroadcastActivities.php` | Modify: inject `<x-whatsapp.webhook-banner />` above table when unsubscribed |
| `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php` | Modify: expose `whatsappAccount` computed property for the view |
| `resources/views/filament/tenant/pages/message-activity-broadcast.blade.php` | Modify: render `<x-whatsapp.webhook-banner :account="$this->whatsappAccount" />` inside `<x-filament-panels::page>` |
| `tests/Feature/Services/Meta/MetaWabaWebhookSubscriptionTest.php` | Create: tests for service helpers & onboarding integration |
| `tests/Feature/Services/Meta/MetaWebhookDiagnosticsSubscriptionTest.php` | Create: tests for diagnostics `SUBSCRIBED` / `NOT SUBSCRIBED` / `ERROR` / read-only |
| `tests/Feature/Console/SubscribeWhatsAppWabasCommandTest.php` | Create: tests for report-only, `--execute`, `--gym=`, backfill |
| `tests/Feature/Filament/WhatsAppWebhookBannerTest.php` | Create: tests for banner visibility across all 3 pages + zero Meta HTTP calls |

---

### Task 1: Schema & `WhatsAppAccount` Model

**Files:**
- Create: `database/migrations/2026_12_30_000001_add_webhook_subscribed_at_to_whatsapp_accounts_table.php`
- Modify: `app/Models/WhatsAppAccount.php`
- Test: `tests/Unit/Models/WhatsAppAccountWebhookSubscriptionTest.php`

**Interfaces:**
- Produces:
  - DB column: `whatsapp_accounts.webhook_subscribed_at` (`timestamp`, nullable, after `waba_status_synced_at`)
  - `WhatsAppAccount::isWebhookSubscribed(): bool`
  - Property docblock `@property Carbon|null $webhook_subscribed_at`

- [ ] **Step 1: Write the failing unit test**

In `tests/Unit/Models/WhatsAppAccountWebhookSubscriptionTest.php`, assert:
- `webhook_subscribed_at` is in `$account->getFillable()`
- `isWebhookSubscribed()` returns `false` when `webhook_subscribed_at` is `null`
- `isWebhookSubscribed()` returns `true` when `webhook_subscribed_at` is set to `now()` and casts to `Carbon`

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app composer test:focus -- tests/Unit/Models/WhatsAppAccountWebhookSubscriptionTest.php`
Expected: FAIL (`isWebhookSubscribed` undefined / column missing).

- [ ] **Step 3: Create migration and update `WhatsAppAccount`**

- Create `database/migrations/2026_12_30_000001_add_webhook_subscribed_at_to_whatsapp_accounts_table.php` adding `$table->timestamp('webhook_subscribed_at')->nullable()->after('waba_status_synced_at');` with proper `dropColumn()` in `down()`.
- Update `app/Models/WhatsAppAccount.php`: add `@property Carbon|null $webhook_subscribed_at`, add `'webhook_subscribed_at'` to `$fillable`, add `'webhook_subscribed_at' => 'datetime'` to `casts()`, add:
  ```php
  public function isWebhookSubscribed(): bool
  {
      return $this->webhook_subscribed_at !== null;
  }
  ```

- [ ] **Step 4: Run migration on test DB and re-run test**

Run: `docker-compose exec -T app php artisan migrate --env=testing`
Run: `docker-compose exec -T app composer test:focus -- tests/Unit/Models/WhatsAppAccountWebhookSubscriptionTest.php`
Expected: PASS.

---

### Task 2: `MetaWabaService` Subscription Helpers & Onboarding Integration

**Files:**
- Modify: `app/Services/Meta/MetaWabaService.php`
- Test: `tests/Feature/Services/Meta/MetaWabaWebhookSubscriptionTest.php`

**Interfaces:**
- Consumes: `WhatsAppAccount::$webhook_subscribed_at` (Task 1), `MetaApiClient::get()` / `post()`
- Produces:
  - `MetaWabaService::isWabaSubscribedToApp(string $wabaId, ?string $accessToken = null): array`
    Returns `array{success: bool, subscribed: bool, status?: int|null, error?: string|null}`
  - `MetaWabaService::subscribeWabaToApp(string $wabaId, ?string $accessToken = null): array`
    Returns `array{success: bool, message?: string, status?: int|null, error?: string|null}`
  - `connectManualWaba()` and `completeEmbeddedSignup()` return arrays additionally include `'webhook_subscribed' => bool` and (on failure) `'webhook_warning' => string`

- [ ] **Step 1: Write failing feature tests**

In `tests/Feature/Services/Meta/MetaWabaWebhookSubscriptionTest.php` (using `Http::fake()` and `config()->set('services.meta.app_id', '847710218291131')`), test:
1. `isWabaSubscribedToApp` returns `['success' => true, 'subscribed' => true]` when `data` contains `whatsapp_business_api_data.id === '847710218291131'` (and also when `data[].id === '847710218291131'`).
2. `isWabaSubscribedToApp` returns `['success' => true, 'subscribed' => false]` when `data` contains only another app ID (`'999999'`).
3. `isWabaSubscribedToApp` returns `['success' => true, 'subscribed' => false]` when `data` is `[]`.
4. `isWabaSubscribedToApp` falls back to `data !== []` only when `services.meta.app_id` is empty.
5. `subscribeWabaToApp` posts to `/{waba_id}/subscribed_apps` and returns `success => true` on HTTP 200; returns `success => false` with sanitized error on HTTP 403/500.
6. `connectManualWaba()` sets `webhook_subscribed_at` and returns `webhook_subscribed => true` when `subscribed_apps` succeeds.
7. `connectManualWaba()` still persists the `WhatsAppAccount` and phone number (no rollback), leaves `webhook_subscribed_at` null, and returns `success => true, webhook_subscribed => false, webhook_warning => ...` when `POST /{waba_id}/subscribed_apps` fails with HTTP 403.
8. `completeEmbeddedSignup()` sets `webhook_subscribed_at` on success and leaves it null with `webhook_subscribed => false` (account still persisted) on failure.

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Services/Meta/MetaWabaWebhookSubscriptionTest.php`
Expected: FAIL (`isWabaSubscribedToApp` undefined).

- [ ] **Step 3: Implement helpers and post-transaction calls in `app/Services/Meta/MetaWabaService.php`**

- Implement `isWabaSubscribedToApp()` checking `data[].whatsapp_business_api_data.id ?? data[].id` against `trim((string) config('services.meta.app_id'))` (fallback: `data !== []` when `app_id` is empty).
- Implement `subscribeWabaToApp()` calling `$this->api->post("/{$wabaId}/subscribed_apps", [], $token)` with `Log::info` on success (masked waba id) and `Log::warning` with `WhatsAppSanitizer::sanitizeError()` on failure.
- Add private helper `subscribeAfterConnect(int $gymId, string $wabaId, string $accessToken): array` returning `['webhook_subscribed' => bool, 'webhook_warning' => ?string]` and updating `WhatsAppAccount::query()->where('gym_id', $gymId)->update(['webhook_subscribed_at' => now()])` only on success.
- Call `subscribeAfterConnect()` **after** `DB::transaction()` returns in both `connectManualWaba()` and `completeEmbeddedSignup()` (skipping only the early-return already-completed branch in `completeEmbeddedSignup()`), merging `webhook_subscribed` (and `webhook_warning` when false) into the returned result array.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Services/Meta/MetaWabaWebhookSubscriptionTest.php tests/Feature/Services/MetaWabaServiceTest.php`
Expected: PASS.

---

### Task 3: `MetaWebhookDiagnostics` Subscription Check

**Files:**
- Modify: `app/Services/Meta/MetaWebhookDiagnostics.php`
- Test: `tests/Feature/Services/Meta/MetaWebhookDiagnosticsSubscriptionTest.php`

**Interfaces:**
- Consumes: `MetaWabaService::isWabaSubscribedToApp()` (Task 2) or `MetaApiClient::get()` directly
- Produces: Additional table row in `MetaWebhookDiagnostics::describe()`: `['META WABA SUBSCRIPTION', $status, $details]`

- [ ] **Step 1: Write failing feature tests**

In `tests/Feature/Services/Meta/MetaWebhookDiagnosticsSubscriptionTest.php`, test:
1. Returns `META WABA SUBSCRIPTION` = `SUBSCRIBED` when `subscribed_apps` includes `config('services.meta.app_id')` — and asserts `whatsapp_accounts.webhook_subscribed_at` stays `null` (read-only guarantee).
2. Returns `META WABA SUBSCRIPTION` = `NOT SUBSCRIBED` with guidance mentioning `php artisan whatsapp:subscribe-wabas --execute --gym=<id>` when `data` is `[]` or contains only a different app ID.
3. Returns `META WABA SUBSCRIPTION` = `ERROR (HTTP 500)` with sanitized message on API failure.
4. Returns `META WABA SUBSCRIPTION` = `NOT CONFIGURED` when `waba_id` is empty.

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Services/Meta/MetaWebhookDiagnosticsSubscriptionTest.php`
Expected: FAIL (missing `META WABA SUBSCRIPTION` row).

- [ ] **Step 3: Add `wabaSubscription()` check in `app/Services/Meta/MetaWebhookDiagnostics.php`**

- Inside `describe()`, after `tokenDiagnostics()` (or right after phone checks), call private `wabaSubscription(MetaApiClient $api, int $gymId, ?string $wabaId): array`.
- Keep strictly read-only: never update `WhatsAppAccount`.
- Never log or print raw `waba_id` or tokens in details.

- [ ] **Step 4: Run test to verify it passes**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Services/Meta/MetaWebhookDiagnosticsSubscriptionTest.php`
Expected: PASS.

---

### Task 4: Opt-in Backfill Command (`whatsapp:subscribe-wabas`)

**Files:**
- Create: `app/Console/Commands/SubscribeWhatsAppWabasCommand.php`
- Test: `tests/Feature/Console/SubscribeWhatsAppWabasCommandTest.php`

**Interfaces:**
- Consumes: `MetaWabaService::isWabaSubscribedToApp()`, `MetaWabaService::subscribeWabaToApp()` (Task 2), `WhatsAppAccount::$webhook_subscribed_at` (Task 1)
- Produces: Artisan command `whatsapp:subscribe-wabas {--execute} {--gym=}`

- [ ] **Step 1: Write failing feature tests**

In `tests/Feature/Console/SubscribeWhatsAppWabasCommandTest.php`, test:
1. Default mode (no `--execute`): queries `GET /{waba_id}/subscribed_apps`, outputs `Eligible`, `Already subscribed`, `Subscribed: 0`, sends **zero** `POST` requests, and does **not** mutate `webhook_subscribed_at`.
2. `--execute`: subscribes unsubscribed WABAs (`POST /{waba_id}/subscribed_apps`), updates `webhook_subscribed_at`, reports `Subscribed: 1`.
3. `--execute` on an already-subscribed WABA with `webhook_subscribed_at === null`: does **not** call `POST`, backfills `webhook_subscribed_at`, counts as `Already subscribed`.
4. `--gym=<id>` filters strictly to that gym.
5. Invalid `--gym=abc` or `--gym=0` returns exit code `FAILURE`.
6. Failed `POST` increments `Failed`, leaves `webhook_subscribed_at` null, and logs sanitized warning without halting remaining gyms.

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Console/SubscribeWhatsAppWabasCommandTest.php`
Expected: FAIL (command not found).

- [ ] **Step 3: Implement `app/Console/Commands/SubscribeWhatsAppWabasCommand.php`**

Mirror `ReconcileWhatsAppDeliveryStatusCommand`:
- Signature:
  ```php
  protected $signature = 'whatsapp:subscribe-wabas
      {--execute : Subscribe unsubscribed WABAs instead of only reporting}
      {--gym= : Restrict inspection and subscription to one gym id}';
  ```
- Query `WhatsAppAccount::query()->where('provider_type', WhatsAppProviderTypeEnum::WABA->value)->whereNotNull('waba_id')->whereRaw("TRIM(waba_id) <> ''")->orderBy('id')` (optional `->where('gym_id', $gymId)`).
- Skip accounts with blank `meta_access_token` (`skipped++`).
- Call `isWabaSubscribedToApp()` via `new MetaWabaService($context, $api)`.
- Report counts (`Eligible`, `Already subscribed`, `Subscribed`, `Failed`, `Skipped`).

- [ ] **Step 4: Run test to verify it passes**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Console/SubscribeWhatsAppWabasCommandTest.php`
Expected: PASS.

---

### Task 5: Reusable `<x-whatsapp.webhook-banner />` Blade Component (Dashboard, Broadcast & Message Activity)

**Files:**
- Create: `resources/views/components/whatsapp/webhook-banner.blade.php`
- Modify: `resources/views/filament/tenant/pages/whatsapp-dashboard.blade.php`
- Modify: `app/Filament/Admin/Pages/WhatsApp/Broadcast.php`
- Modify: `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource/Pages/ListWhatsAppBroadcastActivities.php`
- Modify: `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php`
- Modify: `resources/views/filament/tenant/pages/message-activity-broadcast.blade.php`
- Test: `tests/Feature/Filament/WhatsAppWebhookBannerTest.php`

**Interfaces:**
- Consumes: `WhatsAppAccount::isWabaProvider()`, `WhatsAppAccount::isWebhookSubscribed()` (Task 1)
- Produces: Anonymous Blade component `<x-whatsapp.webhook-banner :account="$account" :support-email="$supportEmail" :support-url="$supportUrl" />`
  - Props: `account` (`?WhatsAppAccount = null`), `supportEmail` (`?string = null`, defaults to `config('mail.from.address')`), `supportUrl` (`?string = null`)
  - Renders nothing unless `$account !== null && $account->isWabaProvider() && filled($account->waba_id) && ! $account->isWebhookSubscribed()`

- [ ] **Step 1: Write failing feature tests**

In `tests/Feature/Filament/WhatsAppWebhookBannerTest.php`, using `Http::fake()` (and asserting `Http::assertNothingSent()`), test:
1. `WhatsappDashboard` renders the warning banner + "Contact Support" CTA when the gym's WABA account has `waba_id` set and `webhook_subscribed_at === null`, and hides it when `webhook_subscribed_at` is set, when Twilio, or when no account exists.
2. `Broadcast` page renders the warning banner when unsubscribed and hides it when subscribed / Twilio / missing.
3. `ListWhatsAppBroadcastActivities` renders the warning banner when unsubscribed and hides it when subscribed.
4. `MessageActivityBroadcast` renders the warning banner when unsubscribed and hides it when subscribed.
5. Zero HTTP requests are sent on any of those page renders (`Http::assertNothingSent()`).

- [ ] **Step 2: Run test to verify it fails**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Filament/WhatsAppWebhookBannerTest.php`
Expected: FAIL (banner text not rendered).

- [ ] **Step 3: Create `<x-whatsapp.webhook-banner />` and reuse it across all 4 pages**

- Create `resources/views/components/whatsapp/webhook-banner.blade.php`:
  - `@props(['account' => null, 'supportEmail' => null, 'supportUrl' => null])`
  - Early guard: only render when `$account instanceof \App\Models\WhatsAppAccount && $account->isWabaProvider() && filled($account->waba_id) && ! $account->isWebhookSubscribed()`.
  - Scoped `<style>` using `.wa-webhook-banner-*` selectors with `.dark` rules and Filament runtime tokens (`--warning-*`), following `docs/codebase/FILAMENT_STYLING.md`.
  - Plain, helpful copy explaining that WhatsApp delivery/read tracking is not yet active for this account (so messages can deliver in WhatsApp while staying in "Sent" status here) and asking the user to contact support/admin to enable webhook subscription.
  - "Contact Support" CTA link using `$supportUrl` when provided, otherwise `mailto:` from `$supportEmail ?? config('mail.from.address')`.
- In `resources/views/filament/tenant/pages/whatsapp-dashboard.blade.php`: place `<x-whatsapp.webhook-banner :account="$this->whatsappAccount" />` inside `<x-filament-panels::page>` (reusing the existing `#[Computed] whatsappAccount` on `WhatsappDashboard.php` — zero extra query).
- In `Broadcast.php`: add a `#[Computed]` `whatsappAccount(): ?WhatsAppAccount` (single DB read per render) and a `Placeholder::make('webhook_subscription_banner')` at the top of `form()` rendering `Blade::render('<x-whatsapp.webhook-banner :account="$account" />', ['account' => $this->whatsappAccount])` with `->visible(fn (): bool => $this->whatsappAccount !== null && $this->whatsappAccount->isWabaProvider() && filled($this->whatsappAccount->waba_id) && ! $this->whatsappAccount->isWebhookSubscribed())`.
- In `ListWhatsAppBroadcastActivities.php`: render `<x-whatsapp.webhook-banner :account="$account" />` above the table via Filament's `render` hook or `table()->header(...)` / `getView()` while preserving header actions and `<x-filament-panels::page>` as the single Livewire root.
- In `MessageActivityBroadcast.php`: add `#[Computed]` `whatsappAccount(): ?WhatsAppAccount` for the tenant, and place `<x-whatsapp.webhook-banner :account="$this->whatsappAccount" />` inside `<x-filament-panels::page>` in `message-activity-broadcast.blade.php`.

- [ ] **Step 4: Run focused tests + Filament styling guardrail**

Run: `docker-compose exec -T app composer test:focus -- tests/Feature/Filament/WhatsAppWebhookBannerTest.php tests/Unit/FilamentScopedStyleTest.php`
Expected: PASS.

---

### Task 6: Final Verification Gate

- [ ] **Step 1: Format & static checks**

Run: `docker-compose exec -T app vendor/bin/pint --dirty --format agent`
Run: `docker-compose exec -T app composer check`
Expected: Exit code 0, zero Pint/PHPStan/guardrail errors.

- [ ] **Step 2: Run full PageScanSmokeTest (page-rendering code changed)**

Run: `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php`
Expected: PASS.

- [ ] **Step 3: Report ready for review (no commit without user authorization)**

Present changed files, test summary, and live rollout instructions:
1. Run migration on live server (`php artisan migrate`).
2. Run `php artisan whatsapp:subscribe-wabas` (report-only) to inspect existing gyms.
3. Run `php artisan whatsapp:subscribe-wabas --execute --gym=3` (backfills `JoyHiren2.webhook_subscribed_at`), then for any other unsubscribed gym.
4. Run `php artisan whatsapp:webhook-health --meta --gym=3` to confirm `META WABA SUBSCRIPTION = SUBSCRIBED`.
