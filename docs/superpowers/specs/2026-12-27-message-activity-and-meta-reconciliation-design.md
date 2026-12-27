# Design: Broadcast-level Message Activity, lazy filters, and Meta reconciliation via Message History API

Date: 2026-12-27
Context: PR #465 / spec #458 review findings from the gym owner.

## Intent and why

Gym staff need a trustworthy delivery-history surface that matches how broadcasts actually work: one broadcast can target 1..N members, so the parent list should have **one row per broadcast run** with its outcome, and a separate page should list that run's recipients with per-message status and provider message id. Separately, the filter dropdowns must not preload years of members/broadcasts, and the opt-in reconciliation command must work against Meta's real API.

## Goals

1. One row per broadcast run in the primary "Message Activity" surface, with broadcast details (title, run status, started/completed/scheduled times, target/sent/failed counts, credits, skip reason).
2. A dedicated read-only broadcast-recipients page listing every recipient of that run (member, phone, `pending`/`sending`/`sent`/`delivered`/`read`/`failed`, sent/delivered times, failure reason, provider message id), with search and status filtering.
3. Non-broadcast (single-member / other) usage-log sends remain visible in a separate surface so no send attempt is lost and no broadcast row is duplicated.
4. All heavy filter option queries are lazy (search-time, bounded, gym-scoped), never eager `pluck()->all()` + `preload()`.
5. `whatsapp:reconcile-delivery-status --execute` fetches real Meta delivery status through Meta's supported Message History API and applies it via `DeliveryStatusIngestion`, updating both the usage log and broadcast recipient.

## Non-goals / anti-goals

- No polling fallback or scheduled reconciliation (ADR-0022 DEC-012).
- No create/edit/delete/resend/manual refresh actions on the new surfaces.
- No schema changes to WhatsApp tables, no column renames (ADR-0022 DEC-013).
- No enabling the disabled legacy `WhatsAppUsageLogResource`.
- No guessed broadcast attribution for failed usage-log rows without a provider message id.
- No new domain glossary term.

## Constraints

- Laravel 12, Filament admin panel, tenant-scoped gym roles via `docs/agents/permissions.md`; migrations create/grant permissions directly on gym-scoped `roles.gym_id` without `setPermissionsTeamId()`.
- `CODING_STANDARDS.md`: table closures stay query-free; options prefetched once in `table()`, not per row.
- `PageScanSmokeTest` must render all new/parameterized pages in the app container.
- Meta Graph API has no `GET /{wamid}` message node (returns HTTP 400, code 100, subcode 33). Official WhatsApp Message History API is `GET /{version}/{phone_number_id}/message_history?message_id={wamid}&fields=id,message_id,events{delivery_status,timestamp,error_description}&limit=25`; tenant `phone_number_id` comes from `MetaContext`.
- Provider event time must be used when available; forward-only rank and masked diagnostics remain via `DeliveryStatusIngestion` / `WhatsAppSanitizer`.

## Approaches considered

1. **Broadcast Filament Resource + separate recipients page + Other Sends page (chosen).** Matches how broadcasts are managed, gives one row per broadcast run, keeps a clean recipient drill-down, and preserves non-broadcast visibility without duplicate rows. Extra admin surface is limited to one navigation entry plus a header link to Other Sends.
2. **Broadcast-only parent rows, no Other Sends surface.** Simpler, but loses single-member/non-broadcast sends from the diagnostic UI (deviates from spec #458 story 32).
3. **Keep per-send usage-log ledger and add a third Broadcast Runs page.** Closest to the original spec, but leaves two overlapping surfaces and does not address the owner's complaint of seeing the same data twice.

## Design

### 1. `WhatsAppBroadcastActivityResource` (Filament Resource, read-only)
- Model `WhatsAppBroadcast`; navigation group `WhatsApp`, label `Message Activity`, sort 7.
- `getPermissionSlug(): 'message_activity'` so permissions are `view_any_message_activity` / `view_message_activity`; a migration creates and grants them to active owners, managers, and receptionists (and global super-admin) alongside the existing `page_message_activity` grant.
- List page: tenant-scoped `where('gym_id', $gymId)`, paginated (10/25/50), default sort `started_at desc` (fallback `created_at desc`), search on title, status filter and started-date range filter.
- Columns: title (links to the recipients page), status badge, scheduled/started/completed times, target/sent/failed counts, credits used, skip reason, and a header/link action to the read-only "Other sends" page.
- View page (read-only) for broadcast details, including a link to the recipient list; no create/edit/delete actions (`canCreate()`, `canEdit()`, `canDelete()` all false).

### 2. Broadcast recipients page (read-only drill-down)
- Keep `MessageActivityBroadcast` at `/message-activity/{broadcast}` as the dedicated recipient page, now reachable from the Resource row and Resource View page, with a back link to the Resource list.
- Verifies broadcast belongs to the authenticated tenant (`abort(404)` otherwise), shares `view_message_activity` permission, lists all `WhatsAppBroadcastRecipient` rows of that run with member name, phone, status, sent/delivered times, failure reason, and provider message id; status filter, search, pagination; no actions.

### 3. Other sends page (read-only)
- Repurpose `MessageActivity` (or a sibling page) as "Other Sends" under the same permission, showing only usage-log rows whose `twilio_message_sid` does not match any tenant-scoped broadcast recipient (anti-join on left join where recipient id is null), plus failed/unlinked rows with `—` broadcast attribution. Same columns/filters as today minus broadcast-run filter. No duplicate of broadcast runs.

### 4. Lazy filter options (issue 2)
- Replace eager `GymMember::pluck()->all()` and `WhatsAppBroadcast::pluck()->all()` with `SelectFilter::getSearchResultsUsing()` (gym-scoped, `limit(25)`, `like` search) and `getOptionLabelUsing()` (single record lookup by selected id, gym-scoped). Remove `->preload()` from all such filters. Apply the same pattern to any new filters.

### 5. Meta reconciliation fix (issue 3)
- Replace `MetaMessagingService::getMessageStatus()`'s `GET /{wamid}` with `GET /{phoneNumberId}/message_history` (using `MetaContext`'s tenant phone number id), query `message_id={wamid}` and `fields=id,message_id,events{delivery_status,timestamp,error_description}`, `limit=25`.
- Select the latest event by timestamp and normalize to the existing `{success, status, timestamp, error_message?}` shape (map `DELIVERED`/`READ`/`SENT`/`FAILED`/`ERROR`, uppercase status via `DeliveryStatus`). Missing phone number id or API error returns a sanitized failure result so the command records a masked skip diagnostic.
- Reconciliation command continues delegating every applied transition to `DeliveryStatusIngestion`, so `delivered_at` comes from the provider event time and both usage log and recipient stay aligned. Twilio path unchanged.

## Tests and verification

- Extend `tests/Feature/WhatsAppMessageActivityTest.php` (broadcast resource grain, recipients page, Other Sends anti-join, tenant isolation, role permissions, read-only, lazy filter query counts/no preload), `tests/Feature/PageScanSmokeTest.php`, and `tests/Feature/Console/Commands/ReconcileWhatsAppDeliveryStatusCommandTest.php` (faked Meta `message_history` response reaching both persisted rows and realtime publish).
- Run focused tests, Pint, `composer check:changed`, and final `PageScanSmokeTest` in the app container after the last page-rendering change.
- Update `docs/whatsapp/feature/whatsapp-filament-resources.md`, ADR-0026 (decision note on the Resource + Other Sends hierarchy and Meta Message History API), and the reconciliation command docs.

## What is left to the builder

- Exact class/migration names and small implementation details; no open product decisions beyond the choices recorded above.
