---
feature: WhatsApp Services, Controllers & Commands
status: active
last_updated: 2026-12-27
related_docs:
  - whatsapp-overview.md
  - whatsapp-templates-fields.md
  - whatsapp-accounts-fields.md
  - whatsapp-observers-notifications.md
---

# WhatsApp Services, Controllers & Commands

## Overview

The WhatsApp feature has several supporting services, API controllers, and an Artisan command that extend beyond the core credit and broadcast systems documented in the main overview.

---

## Services

### WhatsAppVariableResolver

**File:** `app/Services/WhatsAppVariableResolver.php`

Resolves template variable placeholders to actual data from members, gyms, plans, trainers, and payments.

**Available data sources:**

| Group | Key | Example |
|---|---|---|
| Member | `member.name` | John Doe |
| Member | `member.email` | john@example.com |
| Member | `member.phone` | +919876543210 |
| Member | `member.dob` | May 15, 1999 |
| Member | `member.membership_start` | Jan 1, 2026 |
| Member | `member.membership_end` | Jul 1, 2026 |
| Gym | `gym.name` | FitZone Gym |
| Plan | `plan.name` | Premium Monthly |
| Plan | `plan.price` | 1,500 |
| Plan | `plan.duration` | 3 |
| Trainer | `trainer.name` | Mike Coach |
| Trainer | `trainer.phone` | +919876543211 |
| Trainer | `trainer.specialization` | Strength Training |
| Payment | `payment.formatted_amount` | Rs.1,500.00 |
| Payment | `payment.amount` | 1500.00 |
| Payment | `payment.payment_date` | Jan 15, 2026 |
| Payment | `payment.payment_method` | Cash |
| Payment | `payment.invoice_number` | INV-001 |
| Other | `custom` | (user-provided at send time) |

**Key methods:**
- `getAvailableDataSources()` — Returns all source keys with labels and examples
- `getGroupedSelectOptions()` — Returns options grouped for Filament Select dropdowns
- `resolve(template, context)` — Resolves all variables to actual values using member data
- `hasCustomVariables(template)` — Checks if template has any `custom` source variables
- `getCustomVariables(template)` — Returns only variables requiring manual input
- `getSourcesRequiringMember()` — Lists all source keys except `custom`

**Resolution logic:**
- `custom` sources use the `context['custom'][$key]` value
- All other sources traverse the `GymMember` model relationships (gym, membershipPlan, trainer, latestPayment)
- Dates are formatted as `M j, Y`
- Falls back to the placeholder's example value if source data is unavailable

### TemplateFieldMapper

**File:** `app/Services/WhatsApp/TemplateFieldMapper.php`

Normalizes raw template payloads from different WhatsApp providers (Meta WABA and Twilio) into standardized template attributes for database storage and synchronization.

**Key methods:**
- `mapToTemplateFields(rawData, providerType)` — Normalizes provider-specific template structures into a unified dictionary containing `name`, `display_name`, `body`, `category`, `language`, `status`, `provider_sid`, `variables`, `variable_count`, and `variable_placeholder`.
- `sanitizeLanguage(lang, providerType)` — Static helper validating locale/language strings against ISO/BCP47 formats (`^[a-zA-Z]{2,3}(?:[_-][a-zA-Z0-9]{2,8})?$`). Returns fallback default (`MetaTemplateService::defaultTemplateLanguage()` / `en_US` for Meta or `TwilioTemplateService::TWILIO_DEFAULT_LANGUAGE` / `en` for Twilio) when null or invalid.

### WhatsAppTemplateService

**File:** `app/Services/WhatsAppTemplateService.php`

Handles template CRUD, default template creation, multi-language configuration, and (deprecated) Twilio template operations.

**Active methods:**
- `createDefaultTemplates(gymId)` — Creates default templates for a gym from `WhatsAppTemplate::getDefaults()`
- `createTemplate(gymId, CreateTemplateData)` — Creates template with configured or default language (`MetaTemplateService::defaultTemplateLanguage()`) and auto-extracted variables from body
- `updateTemplate(template, UpdateTemplateData)` — Updates template display name, body, category, or language (preserves existing language if omitted)
- `softDeleteTemplate(template)` — Soft deletes template
- `restoreTemplate(template)` — Restores soft-deleted template
- `getApprovedTemplates(gymId)` — Returns approved, active templates sorted by display name
- `validateVariables(template, variables)` — Validates variable count matches template

**Deprecated methods (v1.x):**
- `submitForVerification(template)` — Submits to Twilio Content API for approval (use `TwilioTemplateService` instead)
- `syncTemplateStatus(template)` — Fetches approval status from Twilio API
- `deleteFromTwilio(template)` — Deletes template from Twilio Content API
- `parseVariables(body, variables)` — Delegates to `TemplateVariableHelper`
- `syncTemplatesFromTwilio()` — Syncs all templates from Twilio master account to local DB

### WhatsAppTemplateManager

**File:** `app/Services/WhatsAppTemplateManager.php`

Manages templates for a specific tenant using the Twilio Content API. Supports sandbox mode.

**Constructor:** `__construct(string $tenantId)` — Sets tenant context and sandbox config.

**Methods:**
- `fetchTemplates()` — Fetches approved templates from Twilio Content API. Returns `TemplateFetchResult` DTO.
- `getTemplateByName(templateName)` — Fetches a specific template by friendly name (cached 24h)
- `syncTemplatesToDatabase()` — Syncs Twilio templates to `whatsapp_templates` table (upsert)
- `getTemplate(templateName)` — Returns `WhatsAppTemplate` from DB by name (approved + active)
- `clearCache(templateName?)` — Clears template cache for specific template or all

**Sandbox behavior:** When `config('services.twilio.use_sandbox')` is true, uses master SID/token instead of the gym's subaccount credentials.

### WhatsAppTemplateStatusMapper

**File:** `app/Services/Support/WhatsAppTemplateStatusMapper.php`

Maps provider-specific status strings to `WhatsAppTemplateStatusEnum`.

| Provider Status | Mapped To |
|---|---|
| `APPROVED` | `WhatsAppTemplateStatusEnum::APPROVED` |
| `REJECTED` | `WhatsAppTemplateStatusEnum::REJECTED` |
| `FLAGGED` | `WhatsAppTemplateStatusEnum::REJECTED` |
| `PENDING` | `WhatsAppTemplateStatusEnum::PENDING` |
| `PENDING_DELETION` | `WhatsAppTemplateStatusEnum::PENDING` |
| `UNAPPROVED` | `WhatsAppTemplateStatusEnum::PENDING` |
| `DISABLED` | `WhatsAppTemplateStatusEnum::DISABLED` |
| `PAUSED` | `WhatsAppTemplateStatusEnum::DISABLED` |
| `UNSUBMITTED` | `WhatsAppTemplateStatusEnum::UNSUBMITTED` |

Used by both `ProcessMetaTemplateWebhook` and `ProcessTwilioTemplateWebhook` jobs.

### WhatsAppLeadProcessor

**File:** `app/Services/WhatsAppLeadProcessor.php`

Extends `SocialMediaLeadProcessor` to process WhatsApp Business API lead webhooks.

**Key methods:**
- `processLead(data)` — Main entry point. Extracts lead data, resolves tenant config, creates `Lead` record, sends acknowledgment.
- `verifyWebhook(data, headers)` — Verifies webhook signature using HMAC-SHA256 with `app_secret`
- `extractLeadData(data)` — Parses WhatsApp webhook payload (Business Account format or batch format)
- `extractContactInfo(message)` — Extracts name, email, phone from message text using regex patterns
- `sendAcknowledgmentMessage(lead, config)` — Sends template message acknowledgment if `auto_reply_enabled`

**Webhook verification:**
- For setup verification: checks `hub_verify_token` against configured token
- For message webhooks: verifies `x-hub-signature-256` header using HMAC-SHA256

---

## Web & API Controllers

### EmbeddedSignupController

**File:** `app/Http/Controllers/WhatsApp/EmbeddedSignupController.php`
**Routes:**
- `GET /whatsapp/embedded-signup/redirect/{tenant}` (`whatsapp.embedded-signup.redirect`)
- `GET /whatsapp/embedded-signup/callback` (`whatsapp.embedded-signup.callback`)
- `POST /whatsapp/embedded-signup/manual-connect/{tenant}` (`whatsapp.embedded-signup.manual-connect`)

Handles Meta WhatsApp Business Account (WABA) Embedded Signup onboarding and manual WABA credentials connection:

**Endpoints & Flow:**
1. **Redirect (`redirect`)**:
   - Authorizes tenant gym and user gym association (`abort_unless($user->gyms->contains('id', $gym->id), 403)`).
   - Verifies Embedded Signup feature enablement.
   - Sets session keys `embedded_signup_tenant_id` and `embedded_signup_tenant_slug`.
   - Creates a `WabaSetupSession` (UUID state, 1-hour expiry).
   - Generates Meta OAuth URL and redirects the gym admin.
   - On tenant/config errors, redirects back to the wizard using slug: `?setup_step=whats-app-business`.

2. **OAuth Callback (`callback`)**:
   - Validates `code` and `state` parameters against session tenant IDs and `WabaSetupSession` status (prevents CSRF and cross-tenant state replay).
   - Exchanges code for access token via `MetaApiClient` and debugs token to obtain `waba_id`.
   - Provisions or updates `WhatsAppAccount` with WABA credentials within `DB::transaction` / `Cache::lock`, clearing `webhook_subscribed_at` when `waba_id` changes for an existing gym.
   - After the transaction commits, calls `POST /{waba_id}/subscribed_apps` through `MetaWabaService::subscribeWabaToApp()` (non-blocking: sets `webhook_subscribed_at` on success; logs a sanitized warning and returns `webhook_subscribed: false` with `webhook_warning` on failure without rolling back the connection).
   - Initiates phone number synchronization (`MetaWabaService::syncWabaPhoneNumbers`).
   - Dispatches `ImportWhatsAppTemplatesJob` in the background for automatic template synchronization.
   - Redirects to `?setup_step=whats-app-business` with success flash message.

3. **Manual Connect (`manualConnect`)**:
   - Validates manual input (`waba_id`, `manual_phone_number`, `access_token`) via `ManualConnectRequest`.
   - Verifies and connects WABA credentials using `MetaWabaService::connectManualWaba()`, which clears `webhook_subscribed_at` if `waba_id` changes and runs the same non-blocking post-transaction `POST /{waba_id}/subscribed_apps` call.
   - Dispatches background `ImportWhatsAppTemplatesJob` for template onboarding.
   - Redirects to `route('filament.admin.pages.whats-app-setup', ['tenant' => $tenant, 'setup_step' => 'whats-app-business'])` with `templates_import_pending` flash flag.

**Navigation Pattern:**
- Decoupled from numeric step indices: all redirects explicitly target the semantic step slug `setup_step=whats-app-business`.

---

### WhatsAppTemplateWebhookController

**File:** `app/Http/Controllers/Api/WhatsAppTemplateWebhookController.php`
**Route:** Handles Meta WhatsApp Business API template status webhooks

**Endpoints:**
- `GET` — Webhook verification (`hub_mode`, `hub_verify_token`, `hub_challenge`)
- `POST` — Template status update events

**POST flow:**
1. Verifies `X-Hub-Signature-256` header using HMAC-SHA256 with `services.meta.app_secret`
2. Parses payload for `message_template_status_update` field changes
3. For each entry: extracts `wabaId`, `metaTemplateId`, `event`, `reason`, `previousEvent`
4. Dispatches `ProcessMetaTemplateWebhook` job for async processing

**Security:** Uses `hash_equals()` to prevent timing attacks on signature verification.

### WhatsAppLeadController

**File:** `app/Http/Controllers/Api/WhatsAppLeadController.php`

Minimal controller that injects `WhatsAppLeadProcessor`. Inherits parent `Controller` methods.

---

### WhatsAppFailureClassifier

**File:** `app/Helpers/WhatsAppFailureClassifier.php`

Classifies delivery failures encountered during API interactions into actionable error categories:

**Capabilities:**
- `isConnectionException(Throwable $e)` — Identifies network dropouts, SSL timeouts, and curl connectivity errors (e.g., CURLE 6, 7, 28, 35, 55, 56)
- `isTransientServerError(int $statusCode)` — Checks for HTTP 408, 500, 502, 503, 504, 524
- `isRateLimitException(Throwable $e)` & `isRateLimitStatusCode(int $statusCode)` — Detects HTTP 429 throttling
- `isRateLimitMessage(string $message)` & `isConnectionMessage(string $message)` — Evaluates regex matches on error messages

---

## Jobs & Queues

### SendBroadcastJob

**File:** `app/Jobs/SendBroadcastJob.php`

Orchestrates the entire lifecycle of a broadcast campaign:
1. Deducts required credits upfront (`credits_deducted_upfront = true`).
2. Creates a Laravel Bus batch for real-time progress tracking.
3. Chunks the recipient audience into discrete `SendMessageChunkJob` instances.
4. On batch completion/cancellation, reconciles failed message counts and restores unspent credits via `WhatsAppCreditTransaction`.

### SendMessageChunkJob

**File:** `app/Jobs/SendMessageChunkJob.php`

Processes an isolated chunk of recipients:
1. Verifies member marketing opt-ins and archival status.
2. Resolves template variables per recipient using `WhatsAppVariableResolver`.
3. Calls the underlying messaging provider (`TwilioMessagingService` or `MetaWhatsAppProvider`).
4. Catches exceptions and uses `WhatsAppFailureClassifier` to tag recipient errors.
5. Updates individual recipient statuses (`SENT`, `DELIVERED`, `FAILED`).

---

## Artisan Commands

### ProcessScheduledBroadcastsCommand

**File:** `app/Console/Commands/ProcessScheduledBroadcastsCommand.php`
**Signature:** `whatsapp:process-scheduled-broadcasts`

Runs via the Laravel scheduler to pick up broadcasts whose `scheduled_at` timestamp has arrived and dispatches them to the queue.

### WhatsAppMigrateToIndividualWaba

**File:** `app/Console/Commands/WhatsAppMigrateToIndividualWaba.php`
**Signature:** `whatsapp:migrate-to-individual-waba`

Migrates existing tenants from a shared WABA (WhatsApp Business Account) to individual WABA configurations.

**Options:**
| Option | Description |
|---|---|
| `--dry-run` | Show what would be migrated without making changes |
| `--gym=` | Migrate a specific gym by ID |

**Flow:**
1. Checks `config('services.twilio.use_individual_waba')` — fails if not enabled
2. If `--gym` specified: creates migration for that gym, optionally starts it
3. Otherwise: finds all gyms needing migration, creates migrations in bulk, optionally starts all

**Requires:** `WabaMigrationService` for actual migration logic.

### BackfillWhatsAppUsageLedgerCommand

**File:** `app/Console/Commands/BackfillWhatsAppUsageLedgerCommand.php`
**Signature:** `whatsapp:backfill-usage-ledger {--execute}`

Reports broadcast recipients that carry a provider message id and have no usage-log row. With `--execute` it creates the missing ledger rows in chunks. Without that option it writes nothing. Reruns do not duplicate rows.

### ReconcileWhatsAppDeliveryStatusCommand

**File:** `app/Console/Commands/ReconcileWhatsAppDeliveryStatusCommand.php`
**Signature:** `whatsapp:reconcile-delivery-status {--execute} {--gym=} {--since=} {--limit=}`

Opt-in safety net for sends whose delivery callback was missed. Resolves each gym's provider through `WhatsAppProviderFactory`, selects `whatsapp_usage_logs` rows still in `sent` with a provider message id, and fetches the current status from the source matching the gym's provider:

- **Meta:** `MetaMessagingService::getMessageStatus()` calls the WhatsApp Message History API at `GET /{version}/{phone_number_id}/message_history` with query parameters `message_id={wamid}`, `fields=id,message_id,events{delivery_status,timestamp,error_description}` and `limit=25`, using the tenant's phone number id from `MetaContext` (Meta Graph API has no `GET /{wamid}` message node). It selects the latest event by timestamp (non-positive numeric timestamps are treated as missing, equal timestamps favour the later event), maps `DELIVERED`, `READ`, `SENT`, `FAILED` and `ERROR` (and other statuses case-normalised) into the shared `{success, status, timestamp, error_message?}` result, and keeps `error_description` sanitized only for failed events. A missing phone number id returns a static failure (`Phone number not configured`), a Meta API error returns a sanitized failure, and no matching history entry returns a 404 not-found result, so the command records a masked skip diagnostic (404 as `unknown_message_id`; other failures as `provider_api_error`). A matching entry with no usable `delivery_status` returns `success: true` with a blank status so the command logs a `blank_provider_status` skip instead of conflating it with a missing message. Provider message ids, phone numbers and tokens are never exposed.
- **Twilio:** `TwilioMessagingService::getMessageStatus()` still reads the tenant-scoped message resource; the Twilio path is unchanged.

Without `--execute` it reports eligible, changed, unchanged and skipped counts and writes nothing. With `--execute` every transition is applied through `DeliveryStatusIngestion`, updating both the usage log and the broadcast recipient, using the provider event time when available and requesting the existing coalesced realtime refresh for the gym. `--gym`, `--since` and `--limit` bound the work. Rows without a provider message id, unknown ids, unsupported or blank provider statuses (`blank_provider_status`), provider API failures (including sanitized Meta failures) and rows that became terminal are skipped with masked diagnostics; the console prints a `Skipped by reason:` breakdown and actionable warnings when Meta message history is empty for the configured phone number or a local connection error (such as an unresolvable `REDIS_HOST` on the Windows host) blocks provider lookup. `--limit` bounds both the eligible scan and the missing-id scan. It is idempotent, forward-only, never sends messages and is not scheduled. Twilio status callbacks still omit a timestamp and fall back to processing time for `delivered_at`; that existing limitation is unchanged.

### WhatsAppWebhookHealth

**File:** `app/Console/Commands/WhatsAppWebhookHealth.php`
**Signature:** `whatsapp:webhook-health {--url=} {--check} {--meta} {--gym=}`

Reports whether `META_APP_SECRET` and `META_WHATSAPP_WEBHOOK_VERIFY_TOKEN` are set, prints the callback URL expected by the app, flags loopback/localhost callback URLs as unreachable by Meta (`CALLBACK REACHABILITY: LOCALHOST (NOT PUBLIC)`, failing the health check), and reports the operator record for the `messages` delivery-status field: subscribed, explicitly not subscribed, or not recorded when `META_WEBHOOK_DELIVERY_STATUS_SUBSCRIBED` is unset. With `--meta` (optionally `--gym=`; defaults to the first WABA account) it adds read-only, masked Meta diagnostics: phone `code_verification_status`, `name_status`, `message_history` availability, `META WABA SUBSCRIPTION` (`SUBSCRIBED`, `NOT SUBSCRIBED`, `ERROR (HTTP <status>)`, or `NOT CONFIGURED`, matching `config('services.meta.app_id')` via `GET /{waba_id}/subscribed_apps` without mutating `whatsapp_accounts.webhook_subscribed_at`), token validity and scopes/WABA targets; a non-`VERIFIED` phone verification prints `request_code`/`verify_code`/`register` remediation because Meta can accept sends from an expired number without delivering them or recording history. No access token, full phone number, raw WABA id, or message id is printed. With `--check` it sends the Meta GET verification request and compares the returned challenge. Verification errors do not print the verify token.

### SubscribeWhatsAppWabasCommand

**File:** `app/Console/Commands/SubscribeWhatsAppWabasCommand.php`
**Signature:** `whatsapp:subscribe-wabas {--execute} {--gym=}`

Opt-in command to inspect or subscribe tenant WABA accounts (`provider_type = waba` with a non-blank `waba_id` and `meta_access_token`) to this Meta app via `POST /{waba_id}/subscribed_apps`.

- Default mode is report-only: calls `GET /{waba_id}/subscribed_apps` (exact match against `config('services.meta.app_id')`, falling back to non-empty `data` only when `app_id` is unset), prints `Eligible`, `Already subscribed`, `Subscribed`, `Failed`, and `Skipped` counts, sends no `POST` requests, and makes no database writes.
- With `--execute`: subscribes unsubscribed WABAs, sets `whatsapp_accounts.webhook_subscribed_at` on success, and backfills `webhook_subscribed_at` when already subscribed and still `null`. Per-account failures log a sanitized warning with a masked WABA id and do not stop remaining accounts.
- `--gym=`: restricts inspection and subscription to one positive integer gym id.

Tenant-facing WhatsApp pages (`WhatsappDashboard`, `Broadcast`, `ListWhatsAppBroadcastActivities`, and `MessageActivityBroadcast`) read `whatsapp_accounts.webhook_subscribed_at` directly (no Meta API calls on render) and display the reusable `<x-whatsapp.webhook-banner />` component (`resources/views/components/whatsapp/webhook-banner.blade.php`) with a Contact Support CTA when a WABA account has a `waba_id` and `webhook_subscribed_at` is `null`.

---

## Integration Map

```
Webhook (Meta)
    │
    ▼
WhatsAppTemplateWebhookController
    │
    ▼
ProcessMetaTemplateWebhook (job)
    │
    ├── Uses WhatsAppTemplateStatusMapper
    ├── Updates WhatsAppTemplate.status
    └── Dispatches notification

WhatsAppLeadController
    │
    ▼
WhatsAppLeadProcessor
    │
    ├── Extends SocialMediaLeadProcessor
    ├── Creates Lead record
    └── Sends acknowledgment via WhatsApp API

WhatsAppBroadcastService / ProcessScheduledBroadcastsCommand
    │
    ▼
SendBroadcastJob (Batched)
    │
    ├── Upfront credit reservation
    ├── Dispatches SendMessageChunkJob instances
    │       ├── Uses WhatsAppVariableResolver
    │       ├── Invokes MessagingInterface (Twilio / Meta)
    │       └── Evaluates errors with WhatsAppFailureClassifier
    └── Reconciliation: Refunds failed credits automatically

WhatsAppMigrateToIndividualWaba (CLI)
    │
    ▼
WabaMigrationService
    │
    └── Creates/starts migration records
```

