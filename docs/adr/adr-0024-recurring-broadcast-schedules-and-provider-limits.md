---
title: "ADR-0024: Recurring Broadcast Schedules, Provider Limits and Durable Recurrence"
status: "Accepted"
date: "2026-12-11"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "whatsapp", "broadcast", "recurrence", "provider-limits"]
supersedes: ""
superseded_by: ""
---

# ADR-0024: Recurring Broadcast Schedules, Provider Limits and Durable Recurrence

## Status

**Accepted**

Recorded before feature work for spec [#419](https://github.com/Hirenbhajgotar/gym-management-app/issues/419). Ticket [#420](https://github.com/Hirenbhajgotar/gym-management-app/issues/420) implements the single gating seam and the Settings tab; the series model, generator and resource follow in later tickets. This ADR records no decision that changes the existing confirmation or post-send summary behaviour.

## Context

Broadcasts were one-shot. An operator recreated daily reminders, weekly class notices and monthly fee reminders by hand, and there was no single campaign to audit. The send gate counted local broadcast rows against a hardcoded two-per-day allowance and a hardcoded one-hour cooldown, neither of which reflects what a messaging provider actually permits.

Meta describes its messaging-limit tier as a rolling 24-hour unique-recipient budget, not a number of broadcast jobs. Twilio exposes neither a daily cap nor a cooldown through its API, so no provider can supply a cooldown value for either tenant. When a provider rejects a message for messaging-limit or throttling reasons, the operator currently sees no clear reason on the run, so a campaign can silently under-deliver.

The domain glossary defines **broadcast series** as the standing instruction and **broadcast run** as one actual send. A run must keep the existing recipient, credit, chunked-dispatch and reconciliation semantics so recurrence does not create a second send path.

## Decision

- **DEC-001 — Series and runs data model**: Store a broadcast series as its own tenant-scoped record holding the template, audience mode (audience filter or selected members), cadence, clock times, next-run timestamp, end date, maximum runs, generated-run count, status and pause reason. Each due slot produces a **broadcast run**, which is an ordinary `whatsapp_broadcasts` row with its own recipients, credits, status and outcome, linked back to the series. Recipients are re-derived from the series audience at generation time; credits are checked and reserved for that run's actual recipient count. Index `(status, next_run_at)` for the due-series query. A `broadcast_series_id` column and a non-counting skipped status with a reason are added by later tickets, not by #420.
- **DEC-002 — One broadcast send path**: All creation goes through `BroadcastOrchestrator::createAndDispatch()`. Send Now, one-time Schedule for Later and series runs share the same gate, recipient query and upfront credit reservation. A later ticket adds an optional series-context parameter without changing the direct-send payload or the gate block introduced here. Chunked dispatch, upfront deduction and idempotent refunds from ADR-006 remain unchanged per run.
- **DEC-003 — Metering semantics**: The daily allowance stored on the tenant's WhatsApp account is a count of broadcasts for the local gate today. Meta's messaging-limit tier maps to a rolling 24-hour **unique-recipient budget**; an unlimited tier means no cap and an untiered account falls back to configured defaults. The tier-to-budget sync is a later ticket; #420 records the mapping decision and the authoritative-source storage, not the sync itself.
- **DEC-004 — Provider-aware fallback chain**: Both allowance and cooldown resolve tenant override → provider configuration → legacy global value. The legacy `whatsapp_broadcast_limit_per_day` is retained only as the final fallback, so existing installations keep their behaviour. Twilio has no readable cap, so its allowance is a provider default that the tenant can override. Meta's synced allowance is authoritative over a manual edit; `broadcast_limit_source` distinguishes `manual` from `meta` so the Settings save path never overwrites a synced value. The sync service never writes Twilio tenants.
- **DEC-005 — Local cooldown policy**: Neither provider exposes a cooldown, so it is a local policy with a provider default and a per-tenant override. The daily sync never writes the cooldown column. A cooldown of zero disables the wait. The composer names the exact blocking condition — exhausted allowance, active cooldown, missing template, no recipients or insufficient credits — without changing the confirmation modal or the post-send summary.
- **DEC-006 — Durable recurrence, no delayed jobs**: A five-minute generator selects only active series whose `next_run_at` is due, in bounded batches, creates a scheduled run, and advances the durable timestamp to the next matching slot. Recurrence state lives in the database, so a queue purge or restart cannot silently kill a series and a missed slot is recovered on the next pass. Delayed or hybrid wake-up jobs are rejected. The accepted trade-off is that a chosen slot may be honoured up to five minutes late; the existing scheduled-broadcast poller and chunk jobs remain the only dispatch path.
- **DEC-007 — Settings deep link**: The top-level Settings tab uses the query key `tab` with value `broadcast_limits`, matching the existing `?tab=whatsapp` convention. Filament's `persistTab()` stores the active tab in browser storage only, so `GymSettings::mount()` reads the query parameter and selects the tab server-side; client-side persistence is suppressed while a valid deep link is present. The composer's quota display links to the same URL.
- **DEC-008 — Single gate, unchanged composer contract**: `isSendBlocked()`, `getSendBlockedGuidance()` and the orchestrator read the same limiter. The composer gains the resolved allowance and cooldown and a link to Settings, but the confirmation modal, `sendAnother()` and the post-send summary keep their current runtime behaviour. ADR-0023's discrepancy where `sendAnother()` resets selections is deliberately not "fixed" here. Creating a series is not a send: it intentionally bypasses the per-send gate because it creates no broadcast row and reserves no credits. Every generated run still passes through the same limiter and orchestrator gate as a direct send, so the bypass applies only to the standing instruction, never to an actual run.

## Consequences

### Positive

- **POS-001**: Send Now, Schedule for Later and series runs cannot drift apart, because they pass through one limiter and one orchestrator.
- **POS-002**: An operator can configure a gym's allowance and cooldown from Settings and understand why a send is blocked without inspecting provider APIs.
- **POS-003**: A Meta sync can become authoritative without a manual edit silently restoring a stale value, and Twilio tenants keep a readable local default.
- **POS-004**: Recurrence survives restarts and queue purges; there is no delayed job to lose.
- **POS-005**: Each run keeps its own recipients and credit reservation, so billing and audit remain per-send.

### Negative

- **NEG-001**: The allowance starts as a broadcast count while Meta's authoritative value is a recipient budget; later tickets must make the transition explicit at the gate rather than silently changing the meaning of the same number.
- **NEG-002**: A due slot can be processed up to five minutes late.
- **NEG-003**: The fallback chain adds configuration surface (provider defaults plus legacy keys) that must remain documented and tested.
- **NEG-004**: One skipped run per due slot is acceptable; there is no retry inside the same slot.

## Alternatives Considered

### Schedule each series slot as a delayed queue job

- **ALT-001**: **Description**: Dispatch a delayed job at every future slot when a series is created.
- **ALT-002**: **Rejection Reason**: Clearing or restarting the queue would silently kill a series, and moving thousands of slots would flood the queue. Durable `next_run_at` state is recoverable and cheaper to query.

### Store series runs as a separate broadcast implementation

- **ALT-003**: **Description**: Give series runs their own table and send path.
- **ALT-004**: **Rejection Reason**: It would duplicate audience resolution, credits, chunking and reconciliation, and break ADR-006's single upfront-reservation contract.

### Treat Meta's messaging-limit tier as a count of broadcasts

- **ALT-005**: **Description**: Compare the tier directly against the number of broadcasts sent today.
- **ALT-006**: **Rejection Reason**: The tier is a rolling unique-recipient budget. Counting broadcasts would under- or over-deliver as audience sizes vary.

### Let the sync overwrite all tenant limit fields

- **ALT-007**: **Description**: Write allowance and cooldown together on every sync.
- **ALT-008**: **Rejection Reason**: Twilio exposes no such values and no provider exposes a cooldown; overwriting would erase the local policy. Only the authoritative Meta allowance is synced, and only for Meta tenants.

### Enable the general-settings plugin for the new tab

- **ALT-009**: **Description**: Add the Broadcast Limits fields by enabling `filament-general-settings`.
- **ALT-010**: **Rejection Reason**: The plugin is not registered in this panel and enabling it changes global panel behaviour. The tab belongs on the existing `GymSettings` page.

## Implementation Notes

- **IMP-001**: `app/Services/WhatsApp/BroadcastLimitResolver.php` resolves allowance and cooldown with the DEC-004 chain; `BroadcastRateLimiter` exposes `getQuota()`, `getCooldown()`, `getAllowance()` and `getCooldownMinutes()` without changing its lock behaviour.
- **IMP-002**: Per-tenant columns on `whatsapp_accounts` are `broadcast_daily_limit`, `broadcast_cooldown_minutes` and `broadcast_limit_source`. Provider defaults live in `config/app.php`; the legacy global limit and a global cooldown remain as final fallbacks.
- **IMP-003**: The Settings tab is `getBroadcastLimitsTab()` on `GymSettings`; values persist on the WhatsApp account, not as generic `GymSetting` rows. A source of `meta` prevents manual writes to the allowance.
- **IMP-004**: `resources/views/filament/tenant/pages/broadcast-quota.blade.php` shows remaining allowance, resolved cooldown, active wait and the Settings deep link.
- **IMP-005**: Series lifecycle, skipped statuses, notifications, the generator command and the sync command belong to later tickets; this decision records their contracts so those changes stay compatible.

## References

- **REF-001**: [ADR-0023](../adr/adr-0023-broadcast-composer-and-send-flow.md), the single summary rail, send gate and scoped styling this decision preserves.
- **REF-002**: [ADR-005](../whatsapp/architecture/ADR-005-whatsapp-provider-abstraction.md), the provider boundary and provider-agnostic credit service.
- **REF-003**: [ADR-006](../whatsapp/architecture/ADR-006-whatsapp-broadcast-architecture.md), upfront credit reservation, chunked dispatch and idempotent refunds.
- **REF-004**: [ADR-0022](../adr/adr-0022-whatsapp-usage-ledger-and-delivery-status-ingestion.md), the delivery ledger that supplies sent and failed counts after dispatch.
- **REF-005**: `GLOSSARY.md`, the broadcast series, broadcast run, recipient and audience mode vocabulary used here.
