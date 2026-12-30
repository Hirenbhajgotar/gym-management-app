# WABA Webhook App Subscription Design

**Date:** 2026-12-30
**Status:** Draft — awaiting approval

## Intent & Why

Outbound WhatsApp broadcasts sent from `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` succeed and messages are delivered to recipients' WhatsApp apps, yet `delivered_at` remains `NULL` on both `whatsapp_broadcast_recipients` and `whatsapp_usage_logs`.

Live investigation on `JoyHiren2` (`gym_id = 3`, `waba_id = 1090170190377580`) and Meta App **Fluxfitness** (`847710218291131`) confirmed:

- App-level webhook subscription (`whatsapp_business_account` -> `messages`, `message_template_status_update`, callback `https://fluxfitness.in/api/webhooks/whatsapp/templates-status`) is active and verified.
- Meta test webhooks reach `fluxfitness.in`, pass `X-Hub-Signature-256` verification, and are processed by the `default` queue workers (`ProcessMetaDeliveryStatusWebhook` -> `DeliveryStatusIngestion`).
- `GET /v25.0/1090170190377580/subscribed_apps` returned `{"data": []}`.
- Neither `MetaWabaService` nor `MetaEmbeddedSignupService` ever calls `POST /{waba_id}/subscribed_apps`.
- Manually calling `POST /v25.0/1090170190377580/subscribed_apps` immediately fixed delivery webhooks and populated `delivered_at` on live test broadcasts.

## Goals

1. Automatically subscribe every newly connected WABA (manual and embedded signup) to the Fluxfitness Meta app via `POST /{waba_id}/subscribed_apps`.
2. Persist subscription state on `whatsapp_accounts.webhook_subscribed_at` so UI pages render instantaneously without calling Meta's Graph API.
3. Surface a clear, non-blocking warning banner with a contact-admin/support CTA on tenant **WhatsApp Dashboard**, **Broadcast**, and **Message Activity** pages whenever a gym's WABA has `webhook_subscribed_at === null`, using a single reusable Blade component.
4. Detect unsubscribed WABAs (checking exact `config('services.meta.app_id')` match) in `php artisan whatsapp:webhook-health --meta`.
5. Provide an opt-in backfill command (`php artisan whatsapp:subscribe-wabas`) that defaults to report-only and subscribes WABAs under `--execute` (optionally scoped with `--gym=<id>`).

## Non-Goals

- Changing webhook signature verification, routing, queue configuration, or `DeliveryStatusIngestion` state transitions.
- Adding a one-click "Subscribe Webhooks" button in the SuperAdmin Filament panel (CLI command is sufficient for now).
- Fixing `META PHONE VERIFICATION = EXPIRED` or `META MESSAGE HISTORY = EMPTY` on `JoyHiren2` (separate operational issue).
- Removing existing raw payload logging in `WhatsAppTemplateWebhookController`.

## Anti-Goals

- Calling Meta Graph API on tenant Broadcast or Message Activity page renders.
- Blocking or rolling back WABA onboarding when `subscribed_apps` fails transiently or lacks permissions.
- Logging unmasked WABA IDs, phone numbers, or access tokens.
- Modifying real tenant accounts automatically without `--execute`.

## Approaches Considered

1. **Approach A (Selected):** Connect-time auto-subscribe + `webhook_subscribed_at` column + tenant CTA banner on Broadcast & Message Activity + `whatsapp:webhook-health --meta` check + opt-in `whatsapp:subscribe-wabas` backfill command.
   - *Trade-off:* Slightly larger surface (one migration, one command, one shared Blade partial), but prevents future silent failures, gives tenants immediate visibility, and safely covers existing WABAs.
2. **Approach B (Rejected):** Connect-time auto-subscribe only.
   - *Trade-off:* Smallest diff, but leaves existing tenants broken with no diagnostic visibility or tenant warning.
3. **Approach C (Rejected):** Manual subscription only via Graph API / Business Manager.
   - *Trade-off:* Does not scale for multi-tenant SaaS onboarding.

## Design Decisions

### 1. Database & Model (`whatsapp_accounts`)

- Migration: add nullable timestamp column `webhook_subscribed_at` after `waba_status_synced_at` (or adjacent timestamp column).
- `App\Models\WhatsAppAccount`:
  - Add `'webhook_subscribed_at'` to `$fillable`.
  - Add `'webhook_subscribed_at' => 'datetime'` to `casts()`.
  - Add helper `isWebhookSubscribed(): bool` returning `$this->webhook_subscribed_at !== null`.

### 2. Meta WABA Service (`app/Services/Meta/MetaWabaService.php`)

Add two focused methods using `MetaApiClient`:

- `isWabaSubscribedToApp(string $wabaId, ?string $accessToken = null): array`
  - Calls `GET /{wabaId}/subscribed_apps`.
  - Matches `config('services.meta.app_id')` against `data[].whatsapp_business_api_data.id` or `data[].id` (falls back to non-empty `data` only if `app_id` is empty).
  - Returns `['success' => bool, 'subscribed' => bool, 'error' => ?string, 'status' => ?int]`.
- `subscribeWabaToApp(string $wabaId, ?string $accessToken = null): array`
  - Calls `POST /{wabaId}/subscribed_apps`.
  - Returns `['success' => bool, 'message' => ?string, 'error' => ?string, 'status' => ?int]`.

Onboarding integration (non-blocking, **outside** `DB::transaction()`):

- `connectManualWaba()`: after the DB transaction commits, call `subscribeWabaToApp($wabaId, $metaAccessToken)`.
  - On success: update `webhook_subscribed_at = now()` on the gym's `WhatsAppAccount`, include `'webhook_subscribed' => true`.
  - On failure: log a warning (sanitized error, no token), leave `webhook_subscribed_at = null`, include `'webhook_subscribed' => false` and `'webhook_warning' => '...'`. Do **not** roll back the connection.
- `completeEmbeddedSignup()`: after the DB transaction commits (unless already completed earlier without re-running? Actually, if returning early for an already-completed account, leave it alone; on fresh completion run it outside the transaction). Same success/failure contract.

### 3. Webhook Health Diagnostics (`app/Services/Meta/MetaWebhookDiagnostics.php`)

- Strictly read-only (does not mutate `webhook_subscribed_at`).
- In `describe(?int $gymId = null)`, when `waba_id` is present, check `GET /{waba_id}/subscribed_apps` for exact `config('services.meta.app_id')` match and append row `META WABA SUBSCRIPTION`:
  - `SUBSCRIBED`: app is subscribed to this WABA; delivery/read webhooks can arrive.
  - `NOT SUBSCRIBED`: app is not subscribed to this WABA; run `php artisan whatsapp:subscribe-wabas --execute --gym=<id>`.
  - `ERROR (HTTP <status>)`: sanitized error.
  - `NOT CONFIGURED`: when `waba_id` is missing.

### 4. Backfill Command (`app/Console/Commands/SubscribeWhatsAppWabasCommand.php`)

- Signature:
  ```
  whatsapp:subscribe-wabas
      {--execute : Subscribe unsubscribed WABAs instead of only reporting}
      {--gym= : Restrict inspection/subscription to one gym id}
  ```
- Mirrors `ReconcileWhatsAppDeliveryStatusCommand` conventions:
  - Validates `--gym=` as a positive integer.
  - Queries `WhatsAppAccount` rows where `provider_type = WABA`, `waba_id` is non-blank, and `meta_access_token` is non-blank.
  - Report-only by default (no Meta `POST`, no DB write).
  - Under `--execute`:
    - Checks `isWabaSubscribedToApp()`.
    - If already subscribed: backfills `webhook_subscribed_at` if null and counts as `already_subscribed`.
    - If not subscribed: calls `subscribeWabaToApp()`; on success sets `webhook_subscribed_at = now()` and counts as `subscribed`; on failure logs sanitized warning and counts as `failed`.
  - Outputs summary counts (`Eligible`, `Already subscribed`, `Subscribed`, `Failed`, `Skipped`).

### 5. Reusable Tenant Warning CTA Banner Component

Single anonymous Blade component `resources/views/components/whatsapp/webhook-banner.blade.php` (`<x-whatsapp.webhook-banner :account="$account" />`, styled per `docs/codebase/FILAMENT_STYLING.md` — Filament panel pages do not load app Vite CSS):

- Visibility rule (encapsulated inside the component): render **only** when `$account !== null && $account->isWabaProvider() && filled($account->waba_id) && ! $account->isWebhookSubscribed()`.
- Accepts optional `supportEmail` prop (defaults to `config('mail.from.address')`) and `supportUrl` prop (nullable).
- Zero Meta API calls on render (reads only `whatsapp_accounts`).
- Reused across all 4 tenant WhatsApp surfaces:
  1. `app/Filament/Admin/Pages/WhatsApp/WhatsappDashboard.php` (`resources/views/filament/tenant/pages/whatsapp-dashboard.blade.php`) — inside `<x-filament-panels::page>` using `$this->whatsappAccount`.
  2. `app/Filament/Admin/Pages/WhatsApp/Broadcast.php` — warning `Placeholder` above the composer layout rendering `<x-whatsapp.webhook-banner :account="$this->whatsappAccount" />` (same pattern as `active_series_banner`).
  3. `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource/Pages/ListWhatsAppBroadcastActivities.php` — warning banner above the table reusing the same component.
  4. `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php` (`resources/views/filament/tenant/pages/message-activity-broadcast.blade.php`) — `<x-whatsapp.webhook-banner :account="$this->whatsappAccount" />` inside `<x-filament-panels::page>`.
- Copy & CTA: explains clearly that WhatsApp delivery/read tracking is not yet active for this account (so messages can deliver on WhatsApp while still showing "Sent" here), with a "Contact Support" CTA link (`mailto:` from `config('mail.from.address')` or existing configured support URL).

## Testing Strategy

1. Unit/feature tests for `MetaWabaService::isWabaSubscribedToApp()` and `subscribeWabaToApp()` (exact `app_id` match, wrong app ID, empty `data`, Meta API failure, `Http::fake()`).
2. Tests for `connectManualWaba()` and `completeEmbeddedSignup()`:
   - Success sets `webhook_subscribed_at`.
   - Failure leaves `webhook_subscribed_at` null, logs warning, returns `webhook_subscribed => false`, does **not** roll back account creation.
3. Tests for `MetaWebhookDiagnostics` reporting `SUBSCRIBED`, `NOT SUBSCRIBED`, and `ERROR`.
4. Tests for `whatsapp:subscribe-wabas`:
   - Default report-only sends no `POST` and writes no DB updates.
   - `--execute` subscribes unsubscribed WABAs, sets `webhook_subscribed_at`, skips already-subscribed WABAs (backfilling null timestamp), respects `--gym=`.
5. Livewire/Filament feature tests for WhatsApp Dashboard, Broadcast, Message Activity list, and Message Activity drill-down:
   - Banner visible when WABA account has `webhook_subscribed_at === null`.
   - Banner hidden when `webhook_subscribed_at` is set or account is Twilio / not configured.
6. Run `vendor/bin/pint --dirty`, PHPStan, focused PHPUnit tests, and `PageScanSmokeTest` (once, at the end, since page-rendering code changes).

## Left to the Builder

- Exact inline/Filament-native CSS rules inside `resources/views/components/whatsapp/webhook-banner.blade.php` per `docs/codebase/FILAMENT_STYLING.md`.
- Whether `isWabaSubscribedToApp()` accepts `data[].whatsapp_business_api_data.id` (standard Meta response shape) and `data[].id` as a fallback.
