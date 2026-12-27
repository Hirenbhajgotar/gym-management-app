# Message Activity Resource, Lazy Filters, and Meta Reconciliation Fix Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the overlapping Message Activity pages with a one-row-per-broadcast Filament Resource plus a dedicated recipient drill-down and an "Other sends" surface, make filter options lazy, and fix Meta reconciliation to use Meta's supported Message History API.

**Architecture:** Tenant-scoped read-only Filament admin surfaces backed by `WhatsAppBroadcast` (broadcast runs), `WhatsAppBroadcastRecipient` (recipient drill-down), and `WhatsAppUsageLog` (non-broadcast sends); all delivery-state writes still go through `DeliveryStatusIngestion`. Meta reconciliation resolves the tenant's `phone_number_id` via `MetaContext` and queries `/{phone_number_id}/message_history`.

**Tech Stack:** Laravel 12, PHP 8.2, Filament v5, Livewire/Volt, Spatie permissions, MySQL, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-27-message-activity-and-meta-reconciliation-design.md`

## Global Constraints

- Laravel 12 / PHP 8.2 / `declare(strict_types=1);` / explicit return types / Laravel Pint preset / single quotes.
- Filament v5: all actions from `Filament\Actions\*`; `TextColumn->badge()`; layouts from `Filament\Schemas\Components\*`; business logic out of Resources; table closures stay query-free (`CODING_STANDARDS.md`).
- Tenant scoping on every query and every join, including through `WhatsAppBroadcast::tenantScopedIdSubquery(int $gymId)`. Never a bare `withoutGlobalScopes()`.
- Permissions via migration following `docs/agents/permissions.md`: query `roles.gym_id` directly, never `setPermissionsTeamId()`, flush permission cache.
- After every PHP/Blade edit in dev: `bash scripts/opcache-reset.sh`; final page-rendering verification is `PageScanSmokeTest` in the app container as the last step.
- Never run destructive commands against `gym_app`; use `composer test*`, `--env=testing`, or host isolated DB `composer test:isolated` from a worktree.
- No schema changes to WhatsApp tables, no column renames, no polling/scheduled reconciliation, no manual status-refresh actions, disabled `WhatsAppUsageLogResource` stays disabled.
- Logs and diagnostics never contain raw provider message ids or phone numbers (`WhatsAppSanitizer`).

## Review Focus

- **5-year-old gym with tens of thousands of members/broadcasts:** filter dropdowns must issue bounded search-time queries only — Task 2 asserts no eager `pluck()->all()` / `preload()` and query counts stay constant when data grows.
- **Cross-tenant crafted ids:** Resource records, recipient drill-down, and Other sends must exclude another gym's data — Task 1 and Task 2 assert 404/empty for a foreign broadcast id.
- **Non-broadcast sends disappearing after the Resource switch:** Task 2 asserts an unlinked usage-log row appears exactly once in Other sends and never in the broadcast list.
- **Meta `GET /{wamid}` 400 (#100 subcode 33) repeating:** Task 3 asserts the provider calls `/{phone_number_id}/message_history` with `message_id` and maps `DELIVERED` events (with event timestamp) into both persisted rows via `DeliveryStatusIngestion`.
- **Permissions discoverable by `permissions:sync`:** Task 1 asserts the new Resource permissions are granted to active owner/manager/receptionist and denied to trainer.

---

### Task 1: Broadcast-level Filament Resource and permission migration

**Files:**
- Create: `database/migrations/2026_12_27_000000_create_message_activity_resource_permissions.php`
- Create: `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource.php`
- Create: `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource/Pages/ListWhatsAppBroadcastActivities.php`
- Create: `app/Filament/Admin/Resources/WhatsAppBroadcastActivityResource/Pages/ViewWhatsAppBroadcastActivity.php`
- Modify: `tests/Feature/WhatsAppMessageActivityTest.php`, `tests/Feature/PageScanSmokeTest.php`
- Modify: `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php` (only permission slug/back link constants if needed by this task; full page updates in Task 2)

**Interfaces:**
- Consumes: `WhatsAppBroadcast` model (`gym_id`, `title`, `status`, `scheduled_at`, `started_at`, `completed_at`, `target_count`, `sent_count`, `failed_count`, `credits_used`, `skip_reason`), `BaseResource::getPermissionSlug()`, `WhatsAppBroadcast::tenantScopedIdSubquery(int $gymId)`.
- Produces: `view_any_message_activity` and `view_message_activity` permissions; `WhatsAppBroadcastActivityResource::getUrl('view', ['record' => $broadcast])` and `MessageActivityBroadcast::getUrl(['broadcast' => $broadcast], true, 'admin', $tenant)` link targets.

- [ ] **Step 1: Write failing tests** in `tests/Feature/WhatsAppMessageActivityTest.php` for: (a) migration grants `view_any_message_activity`/`view_message_activity` to active owner, manager, receptionist and not trainer; (b) broadcast Resource list shows exactly one row per `WhatsAppBroadcast` with status, times, counts, skip reason, and links to the recipient page; (c) a broadcast from another gym is not listed and its View page returns 404; (d) Resource has no create/edit/delete actions.
- [ ] **Step 2: Run the failing tests** on isolated DB: `composer test:isolated -- tests/Feature/WhatsAppMessageActivityTest.php --filter=broadcast_activity` and confirm red.
- [ ] **Step 3: Implement the permission migration** creating `view_any_message_activity` / `view_message_activity` permissions and granting them to gym-scoped active owner/manager/receptionist roles (and global super-admin) via `role_has_permissions` insertOrIgnore + permission cache flush.
- [ ] **Step 4: Implement `WhatsAppBroadcastActivityResource`** with `$model = WhatsAppBroadcast::class`, WhatsApp navigation group, label `Message Activity`, `getPermissionSlug(): 'message_activity'`, tenant-scoped `table()` with broadcast-level columns/filters/search and a title/URL column to `MessageActivityBroadcast::getUrl(...)`, `canCreate()/canEdit()/canDelete() => false`, and `getPages()` returning List + View pages.
- [ ] **Step 5: Implement List and View pages** using v5 `Filament\Actions\*` / infolist entries; View page is read-only and links to the recipients page.
- [ ] **Step 6: Update `tests/Feature/PageScanSmokeTest.php`** to register the new Resource List/View routes in the special-case map as needed.
- [ ] **Step 7: Run tests, Pint, static checks** — `composer test:isolated -- tests/Feature/WhatsAppMessageActivityTest.php`, `vendor/bin/pint --dirty`, `composer check:changed`, `php scripts/check-soft-delete-scope.php app`.
- [ ] **Step 8: Commit** on the feature branch with a conventional message referencing PR #465 review findings.

---

### Task 2: Recipients page, Other Sends page, and lazy filter options

**Files:**
- Modify: `app/Filament/Admin/Pages/WhatsApp/MessageActivityBroadcast.php`
- Modify: `app/Filament/Admin/Pages/WhatsApp/MessageActivity.php`
- Modify: `resources/views/filament/tenant/pages/message-activity.blade.php`, `resources/views/filament/tenant/pages/message-activity-broadcast.blade.php`
- Modify: `tests/Feature/WhatsAppMessageActivityTest.php`, `tests/Feature/PageScanSmokeTest.php`

**Interfaces:**
- Consumes: Task 1 `WhatsAppBroadcastActivityResource::getUrl([], true, 'admin', $tenant)`, `view_message_activity` permission.
- Produces: "Other Sends" page showing only usage-log rows with no matching tenant broadcast recipient; recipients page showing all `WhatsAppBroadcastRecipient` rows of one tenant broadcast.

- [ ] **Step 1: Write failing tests** covering: (a) recipients page lists every status including `pending`/`sending`, shows provider message id, search/status filter, pagination, cross-tenant 404, back link and shared `view_message_activity` permission; (b) Other Sends page shows unlinked/non-broadcast usage-log rows with `—` attribution and excludes every usage-log row that belongs to a tenant broadcast; (c) lazy filters assert bounded queries (`getSearchResultsUsing` limit <= 25 with gym scope) and no eager member/broadcast `pluck()->all()` or `preload()`.
- [ ] **Step 2: Run the failing tests** and confirm red.
- [ ] **Step 3: Update `MessageActivityBroadcast.php`** to back-link to the Resource list, share `view_message_activity`, keep tenant `abort(404)`, all recipient columns/filters/pagination, and no actions.
- [ ] **Step 4: Repurpose `MessageActivity.php`** as the "Other Sends" read-only page: same usage-log columns and status/date/member search, but anti-join excluding rows whose `twilio_message_sid` matches a tenant broadcast recipient; drop broadcast-run filter/column (all rows are unlinked); keep `—` placeholder and no actions; update navigation label and Blade view subheading.
- [ ] **Step 5: Replace eager filters everywhere** with `SelectFilter::getSearchResultsUsing()` (gym-scoped, `limit(25)`, `like`) + `getOptionLabelUsing()` (gym-scoped single record) and remove `->preload()`.
- [ ] **Step 6: Update `PageScanSmokeTest`** for the renamed/repurposed surfaces.
- [ ] **Step 7: Run tests, Pint, `composer check:changed`** and verify no query runs per row in table closures.
- [ ] **Step 8: Commit** on the feature branch referencing PR #465 review findings.

---

### Task 3: Fix Meta reconciliation with Message History API

**Files:**
- Modify: `app/Services/Meta/MetaMessagingService.php` (or a dedicated `MetaMessageHistoryService` called from `getMessageStatus`)
- Modify: `app/Console/Commands/ReconcileWhatsAppDeliveryStatusCommand.php` (only if payload normalization needs adjustment)
- Test: `tests/Feature/Console/Commands/ReconcileWhatsAppDeliveryStatusCommandTest.php`

**Interfaces:**
- Consumes: `MetaContext::getPhoneNumberId(): ?string` (tenant `waba_phone_number_id`), `MetaApiClient::get(string $endpoint, array $data = [], ?string $token = null)`, `DeliveryStatusIngestion::applyStatus(string $providerMessageId, string $providerStatus, ?CarbonInterface $occurredAt, ?string $failureReason, int $gymId): bool`.
- Produces: `getMessageStatus(string $messageId): array` returning `{success: true, status: string, timestamp?: string, error_message?: string}` from Meta's Message History events; `{success: false, status: int|null, error?: string}` on failure.

- [ ] **Step 1: Write a failing end-to-end test** faking `GET /{version}/{phone_number_id}/message_history?message_id=...` with an events array containing `DELIVERED` + `timestamp`, running `whatsapp:reconcile-delivery-status --gym=<id> --execute` and asserting `delivered_at` equals the event timestamp on both `whatsapp_usage_logs` and `whatsapp_broadcast_recipients`, plus the coalesced dashboard refresh publish request.
- [ ] **Step 2: Run the test** and confirm it fails on the current `GET /{wamid}` call.
- [ ] **Step 3: Implement the Meta Message History lookup** calling `/{phoneNumberId}/message_history` with `message_id` and `fields=id,message_id,events{delivery_status,timestamp,error_description}`, `limit=25`; select the latest event by `timestamp`, normalize `DELIVERED`/`READ`/`SENT`/`FAILED`/`ERROR` to the existing status shape, include `error_description` as failure reason, and return a sanitized failure result when phone number id is missing or the API errors.
- [ ] **Step 4: Run the reconciliation command test suite** plus `tests/Feature/Services/WhatsApp/DeliveryStatusIngestionTest.php` and `tests/Feature/Http/Controllers/Api/WhatsAppDeliveryAuditTest.php`; verify no raw ids/phone numbers in logs.
- [ ] **Step 5: Run Pint and `composer check:changed`**, then commit referencing PR #465 review findings.

---

### Task 4: Documentation, ADR note, and final verification

**Files:**
- Modify: `docs/whatsapp/feature/whatsapp-filament-resources.md`
- Modify: `docs/adr/adr-0026-waba-verification-ownership-and-delivery-status-reconciliation.md`
- Modify: `docs/whatsapp/feature/whatsapp-services-controllers-commands.md`

**Interfaces:**
- Consumes: Tasks 1–3 delivered code.

- [ ] **Step 1: Update docs** to describe the broadcast-level Resource, recipients page, Other Sends page, permissions, lazy filters, disabled legacy resource, and Meta Message History API endpoint used by reconciliation.
- [ ] **Step 2: Add a short ADR-0026 decision note** recording the broadcast-level hierarchy and why Meta Message History API replaces `GET /{wamid}`.
- [ ] **Step 3: Run full focused verification** in the app container after the last page-rendering change: focused feature suites, `vendor/bin/pint --dirty`, `composer check:changed`, and finally `docker-compose exec -T app php artisan test --compact tests/Feature/PageScanSmokeTest.php`.
- [ ] **Step 4: Commit** docs and record results; push to the existing PR #465 branch and report.
