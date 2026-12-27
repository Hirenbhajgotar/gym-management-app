---
title: "ADR-0026: WABA Verification Ownership and Opt-In Delivery-Status Reconciliation"
status: "Accepted"
date: "2026-12-26"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "whatsapp", "waba-verification", "delivery-tracking", "reconciliation", "notifications"]
supersedes: ""
superseded_by: ""
---

# ADR-0026: WABA Verification Ownership and Opt-In Delivery-Status Reconciliation

## Status

**Accepted**

Recorded after implementation for spec [#458](https://github.com/Hirenbhajgotar/gym-management-app/issues/458), tickets [#459](https://github.com/Hirenbhajgotar/gym-management-app/issues/459) to [#463](https://github.com/Hirenbhajgotar/gym-management-app/issues/463), with documentation in ticket [#464](https://github.com/Hirenbhajgotar/gym-management-app/issues/464). This ADR supersedes no earlier ADR and introduces no schema, migration or column change.

## Context

The glossary separates **WABA verification**, Meta's verdict on the business behind a WABA, from the **Account review verdict**, Meta's decision whether the WABA may operate. The app stored both facts on `whatsapp_accounts`, but several unrelated writers also produced verification changes:

- The twice-daily `whatsapp:sync-waba-status` job passed Meta's `business_verification_status` through `fromMetaVerificationStatus()`, which maps an absent, `NONE` or unrecognized value to `Not Verified`, and then always advanced `verification_status_synced_at`. An older scheduled sync could overwrite a newer webhook verdict, so WABA verification oscillated `Verified` → `Not Verified` → `Verified` while the business had not actually changed.
- Meta phone-number registration inside the same sync job wrote `Verified` whenever registration succeeded and the account was active. That outcome is not a business verification verdict and could contradict Meta's `business_verification_status` in the same job.
- Claiming welcome credits also wrote `Verified`, so a billing action could fabricate a verification state change.

Each persisted change ran through the account-state observer and produced a "WhatsApp account state changed" notification, filling the panel with noise that hid genuine account changes.

Separately, delivery reports can be missed when the Meta `messages` field is not subscribed, when a callback fails after retries, or when a provider event is otherwise lost. The **WhatsApp usage log** then stays `sent` with an empty `delivered_at` even though the member received the message. [ADR-0022](adr-0022-whatsapp-usage-ledger-and-delivery-status-ingestion.md) established the usage log as the dashboard's single source of truth, one shared delivery-status writer, forward-only delivery state, and no polling fallback (DEC-012). A safe way to recover missed delivery reports is needed without reintroducing continuous traffic or a second state writer.

Standard Twilio status callbacks do not require a timestamp, so Twilio callback ingestion falls back to job processing time for `delivered_at`. This existing limitation is recorded here and is not changed by this decision.

## Decision

- **DEC-001 — Meta `business_verification_status` is the sole authority for WABA verification**: For Meta WABA accounts, only Meta's `business_verification_status` (delivered by webhook or the scheduled WABA review sync) may set or clear WABA verification. It remains independent of the Account review verdict (`account_review_status` / operational `status`). Initial onboarding flows — embedded signup completion and manual WABA connection — continue recording Meta's fetched verification status when the account is created.
- **DEC-002 — Scheduled sync writes verification only from a recognized provider value and obeys the event-time guard**: `SyncWabaStatus` still refreshes the WABA name, account review verdict, status timestamps and phone numbers on its twice-daily schedule. It writes `verification_status` only when `business_verification_status` maps through `tryFromMetaVerificationStatus()` to a recognized enum value; absent, empty, `NONE` or unrecognized values skip the verification write entirely and leave the persisted value unchanged. A present value is passed through the same `MetaAccountStateIngestion::isStale()` check used by webhook ingestion against `verification_status_synced_at`, so an older poll cannot overwrite a newer webhook-reported fact and a repeated same-time value changes nothing. Only an accepted verification write advances `verification_status_synced_at`.
- **DEC-003 — Phone-number registration no longer auto-verifies**: `MetaWabaService::syncWabaPhoneNumbersLocked()` no longer writes `verification_status`, `verification_status_synced_at` or `verified_at` after successful registration. Phone registration updates phone-number records only; it cannot contradict Meta's business verification verdict within the same job.
- **DEC-004 — Claiming welcome credits no longer verifies**: `ClaimWelcomeCreditsAction` still activates the account status and grants welcome credits, but no longer writes `verification_status` or `verified_at`. A billing or activation action must not fabricate a verification verdict.
- **DEC-005 — Unknown provider vocabulary is ignored, not downgraded**: Webhook account-state parsing maps `VERIFICATION` values through `tryFromMetaVerificationStatus()`, so absent, `NONE` and unrecognized values return `null` and `MetaAccountStateIngestion` writes no state, rather than falling back to `Not Verified`. Recognized values keep their existing enum mapping.
- **DEC-006 — Genuine provider changes still notify through the existing diff**: The account-state observer, field diff and notification fan-out are unchanged. A notification is produced only when a persisted account fact materially changes: `WABA verification` is inferred from the changed `verification_status` value, the owner receives mail and database notification, and active owners, managers and receptionists receive a database notification. Repeated identical values produce no diff and no notification, and historical notifications are left untouched.
- **DEC-007 — Opt-in reconciliation is the bounded exception to the no-polling position**: The operator-triggered `whatsapp:reconcile-delivery-status` command recovers missed delivery reports from the provider. It is never scheduled, never runs as a daemon and adds no dashboard or background polling, so ADR-0022 DEC-012 remains in force for application surfaces. The command reports eligible, changed, unchanged and skipped counts by default and writes only with `--execute`; `--gym`, `--since` and `--limit` bound the batch.
- **DEC-008 — Reconciliation delegates every write to the shared ingestion service**: The command selects only `whatsapp_usage_logs` rows in `sent` status with a non-empty provider message id (`twilio_message_sid`), ordered deterministically by `sent_at` and `id`. It resolves each gym's provider through `WhatsAppProviderFactory` and fetches the current status from Meta's Message History API (see DEC-011) or Twilio's message resource. Every applied transition goes through `DeliveryStatusIngestion::applyStatus()`, so the usage log and broadcast recipient stay aligned, forward-only and terminal-failure rules apply, status normalization and row locking hold, unknown ids and provider failures are skipped with masked audit logs, and a usage-log change requests the existing coalesced gym-private realtime refresh. The command never sends a message and never invents a delivery timestamp; it uses the provider event time when the response carries one and otherwise relies on the ingestion service's existing processing-time fallback.
- **DEC-009 — Twilio callback timestamp fallback remains unchanged**: The reconciliation command uses a provider event time when one is present. Standard Twilio status callbacks still omit a timestamp and therefore keep falling back to processing time for `delivered_at`; this ADR records the limitation and does not change that contract.

### Decision note — PR #465 review (2026-12-27)

- **DEC-010 — Message Activity is a broadcast-level hierarchy**: The primary read-only delivery-history surface is the tenant-scoped `WhatsAppBroadcastActivityResource` (navigation label `Message Activity`, one row per broadcast run, List and View pages, no create/edit/delete) gated by `view_any_message_activity` and `view_message_activity`. The existing `MessageActivityBroadcast` page remains the read-only recipient drill-down for one broadcast run and shares `view_message_activity`. The former usage-log page is repurposed as the read-only, navigation-hidden **Other Sends** page under the existing `page_message_activity` permission, showing only usage-log rows whose provider message id has no matching tenant-scoped broadcast recipient (anti-join), reached from the **Other Sends** header action on the resource List and View pages. Its member filter options are gym-scoped, bounded and queried lazily (options are not preloaded; search queries are gym-scoped and capped at 25; the selected member resolves to a gym-scoped SQL subquery so unknown or foreign ids return zero rows). The legacy `WhatsAppUsageLogResource` stays disabled.
- **DEC-011 — Meta reconciliation uses the WhatsApp Message History API, not `GET /{wamid}`**: Meta Graph API has no `GET /{wamid}` message node (it returns HTTP 400, code 100, subcode 33). `MetaMessagingService::getMessageStatus()` therefore queries `GET /{version}/{phone_number_id}/message_history` with `message_id={wamid}`, `fields=id,message_id,events{delivery_status,timestamp,error_description}` and `limit=25`, using the tenant's `phone_number_id` from `MetaContext`. It selects the latest event by timestamp (non-positive numeric timestamps are treated as missing and equal timestamps favour the later event), normalises `DELIVERED`, `READ`, `SENT`, `FAILED` and `ERROR` into the existing status result shape, passes the event timestamp as the provider event time, and distinguishes failure modes: a missing phone number id returns the static `Phone number not configured` failure, a Meta API error returns a sanitized failure, no matching history entry returns a 404 result, and a matching entry with no usable `delivery_status` returns `success: true` with a blank status so the command logs a masked `blank_provider_status` skip. Reconciliation still delegates every write through `DeliveryStatusIngestion`; the Twilio path is unchanged.

## Consequences

### Positive

- **POS-001**: WABA verification moves only when Meta reports a recognized business verification verdict, so absent or unknown fields no longer produce false downgrades or notification noise.
- **POS-002**: One provider fact owns WABA verification across webhook ingestion, scheduled sync and onboarding; phone registration and welcome credits cannot overwrite it.
- **POS-003**: Genuine provider-reported verification changes still notify the same staff roles through the same channels, while duplicate values stay quiet.
- **POS-004**: Missed delivery callbacks can be reconciled deliberately in bounded batches, with dry-run review and idempotent, forward-only updates through the shared ingestion path.
- **POS-005**: Both the usage log and broadcast recipient are corrected by the one writer, and an open dashboard receives the existing coalesced refresh request.
- **POS-006**: No scheduled reconciliation or polling traffic is added; the no-polling position continues to govern application surfaces.

### Negative

- **NEG-001**: If Meta omits or misreports `business_verification_status` on a sync, local WABA verification stays at its last recognized value until a later recognized sync or webhook. This is accepted over fabricating a downgrade.
- **NEG-002**: Reconciliation recovers only current provider status for `sent` rows carrying a provider message id. It cannot recover rows without an id, rows whose provider status is unavailable, or history the provider no longer exposes.
- **NEG-003**: A new verification value introduced by Meta is ignored until the enum map recognizes it, so new provider vocabulary needs an explicit mapping change before it can persist or notify.
- **NEG-004**: Twilio callback-derived `delivered_at` may still reflect processing time rather than true delivery when the callback carries no timestamp; reconciliation improves this only where the provider response supplies an event time.

## Alternatives Considered

### Remove the scheduled WABA status sync entirely

- **ALT-001**: **Description**: Rely only on webhooks for account review and verification state and drop the twice-daily job.
- **ALT-002**: **Rejection Reason**: The same job refreshes the account review verdict, status timestamps and phone numbers, and webhooks can be missed. Guarding the verification write preserves the sync without letting it fabricate or reorder verification facts.

### Continue auto-verifying on phone registration and welcome credits

- **ALT-003**: **Description**: Keep writing `Verified` when phone registration succeeds or welcome credits are claimed.
- **ALT-004**: **Rejection Reason**: Neither action is Meta's business verification verdict. Both fabricated state changes and could contradict Meta's actual verification status within the same job.

### Map missing or unknown verification values to `Not Verified`

- **ALT-005**: **Description**: Keep `fromMetaVerificationStatus()` fallback behaviour on the sync and webhook paths.
- **ALT-006**: **Rejection Reason**: An absent field or future provider value produced repeated false downgrade notifications and hid genuine account changes.

### Schedule reconciliation or poll delivery status in the background

- **ALT-007**: **Description**: Run reconciliation on a schedule or poll provider status from a job or the dashboard.
- **ALT-008**: **Rejection Reason**: Continuous provider API traffic and queue work conflict with ADR-0022 DEC-012 and are unnecessary when operator-triggered reconciliation covers missed callbacks. The accepted exception is explicit, bounded invocation only.

### Let reconciliation write `delivered_at` directly

- **ALT-009**: **Description**: Update the usage log and recipient fields directly from the command.
- **ALT-010**: **Rejection Reason**: Delivery state is stored in two places (ADR-0022 NEG-003), so a second writer would let the copies diverge and bypass forward-only ordering, terminal-failure guards and after-commit refresh requests.

## Implementation Notes

- **IMP-001**: Verification ownership lives in `app/Enums/WhatsAppAccountVerificationStatusEnum.php` (`tryFromMetaVerificationStatus()`), `app/Enums/WhatsAppAccountStateChangeKindEnum.php`, `app/Services/WhatsApp/MetaAccountStateIngestion.php` (shared `isStale()` guard), `app/Jobs/SyncWabaStatus.php`, `app/Services/Meta/MetaWabaService.php` and `app/Filament/Admin/WhatsAppSetup/Actions/ClaimWelcomeCreditsAction.php`.
- **IMP-002**: Notifications use `app/Observers/WhatsAppAccountStateChangeObserver.php`, `app/Services/WhatsApp/WhatsAppStateChangeDiff.php`, `app/Jobs/NotifyWhatsAppAccountStateChanges.php` and `app/Notifications/WhatsAppAccountStateChangedNotification.php`.
- **IMP-003**: Reconciliation is `app/Console/Commands/ReconcileWhatsAppDeliveryStatusCommand.php`. Provider lookups use `MetaWhatsAppProvider::getMessageStatus()` and `TwilioWhatsAppProvider::getMessageStatus()` (`TwilioMessagingService::getMessageStatus()` with tenant-scoped REST credentials from `TwilioContext`). `DeliveryStatusIngestion` remains the sole delivery-status writer.
- **IMP-004**: The read-only Message Activity page and broadcast recipient drill-down are tenant-scoped Filament pages documented in `docs/whatsapp/feature/whatsapp-filament-resources.md`. The legacy `WhatsAppUsageLogResource` remains disabled; the provider-message-id column keeps the `twilio_message_sid` name per ADR-0022 DEC-013. No schema change accompanies this decision.
- **IMP-005**: `GLOSSARY.md` is unchanged; existing canonical terms (`WABA verification`, `Account review verdict`, `Provider message id`, `Delivery status`, `WhatsApp usage log`, `Recipient`, `Broadcast run`) cover the feature.

## References

- **REF-001**: [ADR-0022: WhatsApp Usage-Log Ledger and Shared Delivery-Status Ingestion](adr-0022-whatsapp-usage-ledger-and-delivery-status-ingestion.md), the ledger, shared ingestion, forward-only ordering, no-polling position (DEC-012) and provider-message-id column decision this ADR extends.
- **REF-002**: [ADR-0018: Attendance Cache Write-Path Invalidation and Gym-Private Refresh](adr-0018-attendance-cache-write-path-invalidation-and-gym-private-refresh.md), the write-path ownership and no-polling precedent followed by ADR-0022.
- **REF-003**: GitHub issues [#458](https://github.com/Hirenbhajgotar/gym-management-app/issues/458) (spec), [#459](https://github.com/Hirenbhajgotar/gym-management-app/issues/459) (ingestion hardening), [#460](https://github.com/Hirenbhajgotar/gym-management-app/issues/460) (reconciliation command), [#461](https://github.com/Hirenbhajgotar/gym-management-app/issues/461) (Meta verification authority), [#462](https://github.com/Hirenbhajgotar/gym-management-app/issues/462) (Message Activity), [#463](https://github.com/Hirenbhajgotar/gym-management-app/issues/463) (drill-down) and [#464](https://github.com/Hirenbhajgotar/gym-management-app/issues/464) (this record).
- **REF-004**: `GLOSSARY.md`, `docs/whatsapp/feature/whatsapp-filament-resources.md`, `docs/whatsapp/feature/whatsapp-services-controllers-commands.md` and `docs/whatsapp/deployment/webhooks.md`, the vocabulary, page and operator documentation for these surfaces.
