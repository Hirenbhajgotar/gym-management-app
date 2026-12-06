---
title: "ADR-0022: WhatsApp Usage-Log Ledger and Shared Delivery-Status Ingestion"
status: "Accepted"
date: "2026-12-05"
authors: "Hiren Bhajgotar (Maintainer), Backend Engineer"
tags: ["architecture", "decision", "whatsapp", "delivery-tracking", "webhooks", "realtime", "multitenancy"]
supersedes: ""
superseded_by: ""
---

# ADR-0022: WhatsApp Usage-Log Ledger and Shared Delivery-Status Ingestion

## Status

**Accepted**

Recorded after implementation as required by spec [#398](https://github.com/Hirenbhajgotar/gym-management-app/issues/398) and this documentation slice, ticket [#405](https://github.com/Hirenbhajgotar/gym-management-app/issues/405). This ADR supersedes no earlier ADR. It records behaviour delivered in #399–#404 and introduces no schema, migration or column change.

## Context

A completed broadcast could show one recipient carrying a provider message id while the usage log held zero rows for the send and the recipient's delivered timestamp stayed empty. Because the dashboard computed its four figures from the usage log, "Messages Sent", "Delivered", "Failed" and "Delivery Rate" all read zero even though members had received the message. The same failure reproduced on a live, non-sandbox Meta account and on local test data. The dashboard also persisted its computed values with an hour-long cache and never refreshed itself, so correcting the database alone would not update an open page.

Two provider backends already existed behind `WhatsAppProviderFactory`: direct Meta WhatsApp Business API and Twilio, including Twilio subaccounts. They report delivery through different payload shapes — the Meta webhook envelope (`entry` → `changes` → `field: messages` → `value.statuses`) and the Twilio flat status callback (`MessageSid`, `MessageStatus`, `ErrorCode`, `ErrorMessage`) — but share a small status vocabulary. The Meta console callback URL for this installation was not known, and one Meta app has a single callback URL, so the existing template-status endpoint may be the configured one.

The send path also had a throughput constraint: the Meta broadcast path sends concurrently through `Http::pool()`, and a per-message database write inside that pool would regress the largest campaigns. The existing provider-message-id column is named `twilio_message_sid` on both `whatsapp_usage_logs` and `whatsapp_broadcast_recipients`, and it already holds Meta message ids as well as Twilio SIDs.

The realtime precedent comes from [ADR-0018](adr-0018-attendance-cache-write-path-invalidation-and-gym-private-refresh.md): write paths own refresh, the channel is private per gym, and no surface polls.

## Decision

- **DEC-001**: Make the usage log the dashboard's single source of truth. The four figures continue to read from `whatsapp_usage_logs` for the current month: "Messages Sent" is the month's ledger row count, "Delivered" and "Failed" count rows by status, and "Delivery Rate" is delivered divided by the row count. No figure is aggregated from `whatsapp_broadcast_recipients`. Failed send attempts are ledger rows, so they contribute to the row count while consuming zero credits.
- **DEC-002**: Record a broadcast chunk's outcomes in one bulk, idempotent write after response classification. Accepted rows carry the gym, template, provider message id, recipient, one credit used, zero Meta cost, `sent` status and the chunk send time. Failed rows carry zero credits, `failed` status, the sanitized provider error and no provider message id. The write runs in the same transaction as the recipient status and broadcast count updates, so a ledger failure cannot leave recipients terminal with no ledger row.
- **DEC-003**: Rely on the existing unique index on `whatsapp_usage_logs.twilio_message_sid` plus `insertOrIgnore` for accepted-row idempotency. A provider service that already logs an accepted send — the Twilio sequential path, for example — cannot create a second ledger row for the same provider message id. A provider can accept a send without returning an id, and failed rows have no provider id at all, so a job retry of the same chunk also skips any recipient that was already terminal before the invocation for both accepted and failed outcomes. Rows are inserted in chunks of 500 through the `WhatsAppUsageLog` model.
- **DEC-004**: Keep the Meta concurrent send path as concurrent direct HTTP. No per-message logging call or extra database round trip is added inside the `Http::pool()`; the chunk writes its ledger rows once, after the whole pool has been classified.
- **DEC-005**: Ingest delivery statuses through one shared service for both providers. `DeliveryStatusIngestion` normalises the Meta envelope and the Twilio callback form, owns the provider-status-to-recipient mapping (`sent` → sent, `delivered` → delivered, `read` → read, `failed` and `undelivered` → failed), and owns the usage-log mapping (`sent` → sent, `delivered` and `read` → delivered, `failed` and `undelivered` → failed). Intermediate Twilio statuses such as `queued`, `accepted` and `scheduled` carry no forward delivery meaning and are ignored so they cannot downgrade persisted state. Twilio only emits `canceled` for scheduled Messaging Service messages; this app does not schedule WhatsApp sends, so `canceled` is ignored rather than mapped to failed. Twilio ingestion reads the WhatsApp `MessageSid`/`MessageStatus` contract and does not fall back to the SMS-specific `SmsSid`/`SmsStatus` fields.
- **DEC-006**: Accept `field: messages` delivery statuses on both Meta webhook endpoints, `/api/webhooks/whatsapp/messages` and `/api/webhooks/whatsapp/templates-status`. The template-status endpoint keeps handling `message_template_status_update` and routes each change by field, so a mixed envelope processes both branches without one swallowing the other. Both GET verification handlers return the hub challenge when the mode is `subscribe` and the verify token matches. POST payloads are validated from `X-Hub-Signature-256` against the configured Meta app secret with a timing-safe comparison. Delivery work is queued only when the signed envelope contains a non-empty `value.statuses` array; an inbound-only `field: messages` change is acknowledged without work. All WhatsApp webhook POSTs share a generous per-IP global limit (default 600 requests/minute) and a separate invalid-signature-only limit (default 20 attempts/minute); correctly signed provider bursts are not counted by the invalid-attempt limiter, so large broadcasts are not throttled for being legitimate.
- **DEC-007**: Queue delivery-status work. The controller validates the request and dispatches `ProcessMetaDeliveryStatusWebhook` or `ProcessTwilioDeliveryStatusWebhook`; the job applies each status through the shared service. The provider receives a fast acknowledgement while a slow database or transient failure retries asynchronously.
- **DEC-008**: Enforce forward-only status transitions with a rank guard. Recipient ranks are pending < sending < sent < delivered < read; failure is terminal and may only replace a recipient whose current rank is at most sent. Duplicate and out-of-order events change nothing, so a late `sent` callback cannot downgrade a delivered message. A delivered or read event sets the recipient's delivered timestamp and a failure sets its failure reason. In the usage log, `read` folds into `delivered` because the status enum has no read case and a read receipt implies delivery; delivered and read set the delivered timestamp, and failure or undelivered set failed status and the error message.
- **DEC-009**: Use the provider's event time where one is supplied — Meta epoch seconds, or the Twilio callback timestamp when present — and fall back to the current time. Look up both the recipient and the usage log by provider message id. The write paths commit both copies in one database transaction and request the realtime publish only after commit, so the recipient and ledger state cannot diverge. An unknown id is logged as a warning with the id masked and is still acknowledged successfully so the provider does not retry forever.
- **DEC-010**: Publish realtime updates on the gym-private channel `gym.{gymId}.whatsapp` through the `WhatsAppStatsUpdated` event and the broadcast name `WhatsAppStatsUpdated`. The event implements broadcast-now and dispatch-after-commit, carries only the gym id and a timestamp, and is authorised for active members of that gym. The dashboard registers an Echo private-channel listener, drops the persisted computed values, and reloads the usage-log figures in place when the event arrives.
- **DEC-011**: Coalesce bursts of writes per gym. The broadcast chunk job requests a publish after its ledger transaction, and `DeliveryStatusIngestion` requests one whenever a usage-log row changes; a recipient-only change does not request a publish because it cannot move the dashboard. `WhatsAppStatsPublisher` queues the same unique job per gym with a two-second delay, so a large chunk or callback batch produces at most one broadcast inside the window.
- **DEC-012**: Add no polling fallback. If the socket server is unavailable, an open dashboard stays stale until the next event or a page reload. This trade-off is accepted to avoid continuous traffic and to keep one refresh contract.
- **DEC-013**: Keep the existing `twilio_message_sid` column name and treat it as the provider message id: a Meta message id (`wamid…`) or a Twilio message SID. No rename, migration or column addition accompanies this decision; the shared ingestion and the backfill both rely on this provider-agnostic meaning.
- **DEC-014**: Give Twilio the same delivery parity. Outbound text, template and test sends pass an absolute per-message `statusCallback` pointing at `/api/webhooks/twilio/status`, so delivery events arrive without console configuration. Callback signatures are bound to the matched message: the controller resolves the gym from the usage log or broadcast recipient that carries `MessageSid`, and accepts only the configured master token or an account token that belongs to that same gym. An `AccountSid` named by the callback is used only when it resolves to the matched gym; a subaccount token from another gym is rejected even though it is a valid Twilio token. An unknown `MessageSid` has no gym to bind to, so only the master token can authenticate it. The queued ingestion then writes the real status, delivered timestamp and error message through the shared service.
- **DEC-015**: Provide an opt-in backfill command for sends recorded before the ledger existed. `whatsapp:backfill-usage-ledger` reports eligible, inserted and skipped rows by default and writes only with `--execute`. It sources broadcast recipients that carry a provider message id and have no usage log, maps read to delivered, copies status, sent time, delivered time only when one exists, and the failure reason, gives accepted rows one credit and failed rows zero, and is chunked and idempotent on a second run. The existence check is scoped to each row's gym, so a ledger row for the same provider id in another gym does not mark a recipient skipped. It never sends a message and never invents a delivery timestamp.
- **DEC-016**: Deliberately keep the provider-message-id lookups unscoped by gym. A provider callback has no tenant context, and the unique index on `whatsapp_usage_logs.twilio_message_sid` makes the id a global key, so scoping the lookup would require reading the gym from the payload rather than from the message row. Tenancy is enforced instead by the signature-to-gym binding in DEC-014 and by the dashboard figures always filtering on the authenticated gym. This is an explicit exception to the project's usual tenant-scoped reads, not an oversight. The chunk ledger writer and the shared ingestion still write only the gym recorded on the matched broadcast/usage row.
- **DEC-017**: Consolidate the delivery-status mechanics inside the ingestion service. A small `DeliveryStatus` enum local to `App\Services\WhatsApp` owns the provider-to-recipient and provider-to-usage-log mapping, one shared rank helper owns forward-only and terminal-failure ordering for both write targets, and a single `shouldApply` rule replaces the duplicated per-target algorithms. A full split of `DeliveryStatusIngestion` into separate Meta and Twilio adapters, or a wider public status enum, is consciously deferred: the service is still one contained unit and the split would add indirection without changing behaviour.

## Consequences

### Positive

- **POS-001**: A completed broadcast now produces one usage-log row per accepted send and per API failure, so the dashboard's four figures reflect recorded send attempts instead of reading zero.
- **POS-002**: Broadcast and non-broadcast sends share one ledger, so usage and cost reconciliation no longer depend on which send path produced the message.
- **POS-003**: Both providers and both Meta callback URLs converge on one ingestion service, so status mapping, duplicate handling and ordering rules cannot drift apart.
- **POS-004**: Duplicate and out-of-order provider retries are harmless, and a late success cannot resurrect a failed or downgrade a delivered message.
- **POS-005**: The realtime channel is private per gym and authorised for active members, so one tenant can never observe another tenant's delivery activity.
- **POS-006**: The chunk write stays one bulk operation and the Meta pool stays concurrent, preserving broadcast throughput.
- **POS-007**: The backfill is explicit, report-first and idempotent, so historical test data can be adopted deliberately rather than silently rewritten.

### Negative

- **NEG-001**: With no polling, a missed broadcast leaves an open dashboard stale until the next event or a manual reload.
- **NEG-002**: Accepted-row idempotency depends on the provider returning a message id. A row without one cannot be deduplicated by the unique index, so accepted rows without an id, like failed rows, rely on the already-terminal recipient guard to survive a chunk rerun.
- **NEG-003**: Delivery state is stored twice, on the recipient and in the usage log, so both must be updated together. The shared ingestion service is the only writer that keeps them aligned.
- **NEG-004**: The usage log cannot report a read separately; a read receipt is recorded as delivered. Read reporting remains a recipient-level feature.
- **NEG-005**: The dashboard's "Messages Sent" is the ledger row count, so failed attempts are included in that figure even though they consume no credits.
- **NEG-006**: The backfill adopts only outcomes already recorded on recipients; it does not recover callbacks that were never received, and it does not publish a realtime update, so adopted rows appear on the next page load.

## Alternatives Considered

### Aggregate the dashboard from broadcast recipients

- **ALT-001**: **Description**: Compute the four figures from recipient rows instead of usage logs.
- **ALT-002**: **Rejection Reason**: Recipients exist only for broadcasts, so non-broadcast sends would disappear from usage and cost reporting, and the same delivery state would acquire a second reporting source.

### Log each send inside the Meta concurrent pool

- **ALT-003**: **Description**: Write a usage-log row from inside each concurrent HTTP call.
- **ALT-004**: **Rejection Reason**: Adds a database round trip per message to the throughput-critical path and duplicates the chunk's bulk ledger write.

### Separate ingestion per provider or one Meta endpoint

- **ALT-005**: **Description**: Give Meta and Twilio their own status services, or handle delivery only on the messages endpoint.
- **ALT-006**: **Rejection Reason**: Separate services let status mapping and ordering rules drift, and the configured Meta callback URL is unknown, so restricting delivery statuses to one endpoint could silently break live tracking.

### Poll the dashboard as a fallback

- **ALT-007**: **Description**: Poll the usage log on a short interval so the dashboard eventually refreshes even without a socket event.
- **ALT-008**: **Rejection Reason**: Generates continuous traffic, conflicts with the project's no-new-polling position, and still serves stale data for one interval. The accepted trade-off is staleness until the next event or reload.

### Rename the provider-message-id column

- **ALT-009**: **Description**: Rename `twilio_message_sid` to a provider-neutral name before recording delivery statuses.
- **ALT-010**: **Rejection Reason**: The rename would touch models, jobs, controllers, tests and both tables for no behavioural gain, and the existing column already holds both provider id shapes.

### Run the backfill automatically

- **ALT-011**: **Description**: Adopt historical recipients silently during deployment.
- **ALT-012**: **Rejection Reason**: Historical test and seed data would enter the ledger without review. Reporting first and requiring `--execute` makes adoption deliberate and auditable.

### Add a read status to the usage log

- **ALT-013**: **Description**: Extend the usage-log status enum with `read` so the ledger mirrors the recipient vocabulary exactly.
- **ALT-014**: **Rejection Reason**: A read receipt already implies delivery for reporting, and adding a status would require a schema and enum change that this decision explicitly avoids.

## Implementation Notes

- **IMP-001**: The ledger writer is `app/Services/WhatsApp/BroadcastUsageLedger.php`; the shared ingestion is `app/Services/WhatsApp/DeliveryStatusIngestion.php` with the contained `app/Services/WhatsApp/DeliveryStatus.php` enum; the queued jobs are `app/Jobs/ProcessMetaDeliveryStatusWebhook.php` and `app/Jobs/ProcessTwilioDeliveryStatusWebhook.php`. `SendMessageChunkJob` calls the ledger inside the recipient/count transaction and requests the stats publish after commit. `DeliveryStatusIngestion` updates the recipient and usage log in one transaction and requests its publish only after commit. Message ids are masked for logs through `WhatsAppSanitizer::maskMessageId()`.
- **IMP-002**: `WhatsAppStatsPublisher` queues `PublishWhatsAppStats` with a two-second delay and after-commit semantics. The job is unique per gym id, retries three times with a five-second backoff, and broadcasts `WhatsAppStatsUpdated` on `gym.{gymId}.whatsapp`. Channel authorisation lives in `routes/channels.php`.
- **IMP-003**: `WhatsappDashboard` removes `persist` and `cache` from its computed properties, listens on `echo-private:gym.{gymId}.whatsapp,.WhatsAppStatsUpdated`, and unsets `usageStats`, `creditBalance` and `whatsappAccount` before reloading header state.
- **IMP-004**: Twilio sends pass `statusCallback` from `TwilioMessagingService` and `TwilioWhatsAppService`; the route is named `api.webhooks.twilio.status`. Signature validation also checks the request URL and the configured application URL because Twilio signs the absolute URL it was given. The accepted token set is the master token plus the account token that belongs to the gym resolved from the matched `MessageSid`; an `AccountSid` naming another gym is rejected. There is no environment bypass: callbacks are signature-checked everywhere.
- **IMP-005**: Run the backfill with `php artisan whatsapp:backfill-usage-ledger` to report, then `php artisan whatsapp:backfill-usage-ledger --execute` to write. Counts are `eligible`, `inserted` and `skipped`, where a duplicate provider id, an existing ledger row or a row consumed by a concurrent writer counts as skipped.
- **IMP-006**: No migration, schema change or column rename is part of this decision. The existing unique index on `whatsapp_usage_logs.twilio_message_sid` and the existing composite index on `whatsapp_broadcast_recipients` are unchanged; the field documentation now describes the provider-agnostic meaning of the column and the write paths that use it.
- **IMP-007**: Structured logs cover rejected signatures, unknown provider message ids (masked), unsupported or intermediate statuses (masked), applied statuses and job/broadcast failures.
- **IMP-008**: Verification lives at the existing seams: the broadcast chunk job, both Meta webhook endpoints, the Twilio status endpoint, the Twilio messaging service, the dashboard Livewire page, the stats event and publish job, and the backfill command. No new test infrastructure is introduced.

## References

- **REF-001**: [ADR-0018: Attendance Cache Write-Path Invalidation and Gym-Private Refresh](adr-0018-attendance-cache-write-path-invalidation-and-gym-private-refresh.md) — write-path ownership, gym-private channels and the no-polling position this decision follows.
- **REF-002**: [ADR-005: WhatsApp Provider Abstraction](../whatsapp/architecture/ADR-005-whatsapp-provider-abstraction.md) and [ADR-006: WhatsApp Broadcast Architecture](../whatsapp/architecture/ADR-006-whatsapp-broadcast-architecture.md) — the provider factory and broadcast chunk architecture this decision extends.
- **REF-003**: GitHub issues [#398](https://github.com/Hirenbhajgotar/gym-management-app/issues/398) (spec), [#399](https://github.com/Hirenbhajgotar/gym-management-app/issues/399) (chunk ledger), [#400](https://github.com/Hirenbhajgotar/gym-management-app/issues/400) (Meta ingestion), [#401](https://github.com/Hirenbhajgotar/gym-management-app/issues/401) (template-status endpoint), [#402](https://github.com/Hirenbhajgotar/gym-management-app/issues/402) (Twilio parity), [#403](https://github.com/Hirenbhajgotar/gym-management-app/issues/403) (realtime dashboard), [#404](https://github.com/Hirenbhajgotar/gym-management-app/issues/404) (backfill) and [#405](https://github.com/Hirenbhajgotar/gym-management-app/issues/405) (this record).
- **REF-004**: `docs/whatsapp/database/whatsapp-usage-logs-fields.md`, `docs/whatsapp/database/whatsapp-broadcast-recipients-fields.md`, `docs/whatsapp/database/whatsapp-broadcasts-fields.md` and `GLOSSARY.md` — the field and vocabulary documentation that carries these terms.
