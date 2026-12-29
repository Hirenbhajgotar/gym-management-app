---
table: whatsapp_usage_logs
feature: WhatsApp Integration
status: draft
related_docs:
  - ../feature/whatsapp-overview.md
---

# whatsapp_usage_logs

The WhatsApp usage ledger. One row records each accepted send and each API failure, and the WhatsApp dashboard reads its monthly figures from these rows. Used for analytics, billing reconciliation, delivery reporting, and usage tracking.

## Columns

| Column | Type | Nullable | Default | Description |
|--------|------|----------|---------|-------------|
| `id` | bigint | no | auto | Primary key |
| `gym_id` | bigint | no | — | FK to `gyms.id` |
| `whatsapp_template_id` | bigint | yes | null | FK to `whatsapp_templates.id` (null for test messages) |
| `twilio_message_sid` | varchar | yes | null | Provider message id (named for backward compatibility; holds a Meta message id or a Twilio message SID) |
| `recipient` | varchar | no | — | Recipient phone number |
| `credits_used` | int | yes | null | Credits consumed (typically 1) |
| `twilio_cost` | decimal(10,4) | yes | null | Provider cost for this message |
| `status` | varchar | yes | null | Message status enum (`WhatsAppUsageLogStatusEnum`) |
| `error_message` | varchar | yes | null | Error details if delivery failed |
| `sent_at` | timestamp | yes | null | When the message was sent |
| `delivered_at` | timestamp | yes | null | When the message was confirmed delivered |
| `created_at` | timestamp | yes | null | Creation timestamp |
| `updated_at` | timestamp | yes | null | Last update timestamp |

## Indexes

| Index | Columns | Type | Description |
|-------|---------|------|-------------|
| Primary | `id` | primary | Auto-increment |
| Unique | `twilio_message_sid` | unique | One ledger row per provider message id; accepts multiple nulls |
| Index | `gym_id`, `sent_at` | composite index | Gym-scoped date-range queries (the dashboard's monthly read) |

## Relationships

| Method | Type | Related Model | FK |
|--------|------|---------------|----|
| `gym()` | BelongsTo | `Gym` | `gym_id` |
| `template()` | BelongsTo | `WhatsAppTemplate` | `whatsapp_template_id` |

## Key Helper Methods

| Method | Returns | Description |
|--------|---------|-------------|
| `isDelivered()` | bool | Status is `DELIVERED` |
| `isFailed()` | bool | Status is `FAILED` |
| `isSent()` | bool | Status is `SENT` |
| `markAsDelivered()` | void | Sets status to DELIVERED, delivered_at |
| `markAsFailed()` | void | Sets status to FAILED, error_message |

## Write Paths

### Broadcast chunk ledger

`SendMessageChunkJob` records every outcome for a chunk after the provider responses have been classified. The write runs in the same transaction as the recipient status updates and the broadcast counts, so a ledger failure cannot leave recipients terminal with no ledger row. Rows are inserted in bulk in chunks of 500.

| Outcome | `twilio_message_sid` | `credits_used` | `twilio_cost` | `status` | `error_message` | `sent_at` |
|---------|----------------------|----------------|---------------|----------|-----------------|-----------|
| Accepted send | Provider message id | 1 | 0 | `sent` | null | Chunk send time |
| API failure | null | 0 | 0 | `failed` | Sanitized provider error | Chunk send time |

The existing unique index on `twilio_message_sid` plus `insertOrIgnore` makes accepted rows idempotent. A sequential provider path that already logged the accepted send cannot create a second row for the same provider message id, and a job retry skips recipients that were already terminal before the invocation so failed rows are not appended twice.

### Provider services and the backfill

Sequential provider services also write accepted sends through `WhatsAppCreditService::logUsage()` or their own usage logging. The unique provider message id keeps that write idempotent with the chunk ledger write.

`php artisan whatsapp:backfill-usage-ledger` adopts broadcast recipients that already carry a provider message id but have no usage-log row. It reports counts by default and writes only with `--execute`. The backfill gives accepted sends one credit and failed sends zero, copies the recipient's sent time and failure reason, copies a delivered timestamp only when one exists, and maps read to delivered. It is chunked and safe to rerun.

## Update Paths

`DeliveryStatusIngestion` looks up the ledger row by provider message id when a Meta or Twilio delivery status arrives. Updates move forward only.

| Provider status | Ledger status | Other changes |
|-----------------|---------------|---------------|
| `sent` | `sent` | — |
| `delivered` | `delivered` | Sets `delivered_at` to the provider event time |
| `read` | `delivered` | Sets `delivered_at` to the provider event time; the ledger has no read status |
| `failed`, `undelivered`, Twilio `canceled` | `failed` | Sets `error_message` to the provider failure reason |

Intermediate Twilio statuses such as `queued`, `accepted` and `scheduled` carry no forward delivery meaning and are ignored. A duplicate or out-of-order status changes nothing, and a completed delivery cannot be downgraded to sent or failed. An unknown provider message id is logged with the id masked and the callback is still acknowledged. A ledger update also requests the gym's realtime dashboard refresh.

`php artisan whatsapp:reconcile-delivery-status` is the opt-in safety net for missed callbacks. It reports eligible, changed, unchanged and skipped counts by default and writes only with `--execute`, delegating every transition through `DeliveryStatusIngestion` so the ledger and recipient stay aligned. It selects only `sent` rows carrying a provider message id, bounds work with optional `--gym`, `--since` and `--limit`, uses the provider event time when available, and never schedules polling or sends a message. A usage-log change requests the gym's coalesced realtime dashboard refresh. Standard Twilio status callbacks still omit a timestamp and fall back to job processing time for `delivered_at`; the reconciliation command does not change that callback contract.

## Usage Log Status Flow

```
QUEUED → SENDING → SENT → DELIVERED
                 ↓
               FAILED / UNDELIVERED
```

Delivery callbacks may skip ahead (for example, `sent` directly to `read`, recorded as delivered) and never move backwards.

## Dashboard Read

The WhatsApp dashboard reads the current month's rows for the signed-in gym. "Messages Sent" is the row count, "Delivered" and "Failed" count rows by status, and "Delivery Rate" is delivered divided by the row count. Failed attempts are ledger rows, so they count toward "Messages Sent" without consuming credits. The dashboard does not aggregate broadcast recipients.

## Migration History

- `2026_02_12_133639` — Initial creation

No migration accompanied the delivery-tracking work; the unique provider-message-id index already existed.
