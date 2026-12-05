---
table: whatsapp_broadcast_recipients
feature: WhatsApp Integration
status: draft
last_updated: 2026-12-05
related_docs:
  - ../feature/whatsapp-overview.md
  - whatsapp-usage-logs-fields.md
---

# whatsapp_broadcast_recipients

Tracks individual recipients within a broadcast campaign. One row per member per broadcast, including the provider's delivery outcome for that member.

## Columns

| Column | Type | Nullable | Default | Description |
|--------|------|----------|---------|-------------|
| `id` | bigint | no | auto | Primary key |
| `whatsapp_broadcast_id` | bigint | no | — | FK to `whatsapp_broadcasts.id` |
| `member_id` | bigint | no | — | FK to `gym_members.id` |
| `phone_number` | varchar | no | — | Recipient phone number |
| `member_name` | varchar | no | — | Recipient's name (denormalized for performance) |
| `status` | varchar | yes | null | Recipient status enum (`WhatsAppBroadcastRecipientStatusEnum`) |
| `twilio_message_sid` | varchar | yes | null | Provider message id (named for backward compatibility; holds a Meta message id or a Twilio message SID) |
| `failure_reason` | varchar | yes | null | Error details if delivery failed |
| `sent_at` | timestamp | yes | null | When the message was sent |
| `delivered_at` | timestamp | yes | null | When the message was confirmed delivered |
| `created_at` | timestamp | yes | null | Creation timestamp |
| `updated_at` | timestamp | yes | null | Last update timestamp |

## Indexes

| Index | Columns | Type | Description |
|-------|---------|------|-------------|
| Primary | `id` | primary | Auto-increment |
| Index | `whatsapp_broadcast_id`, `status` | composite index | Broadcast-scoped queries filtered by recipient status |

## Relationships

| Method | Type | Related Model | FK |
|--------|------|---------------|----|
| `broadcast()` | BelongsTo | `WhatsAppBroadcast` | `whatsapp_broadcast_id` |
| `member()` | BelongsTo | `GymMember` | `member_id` |

## Key Helper Methods

| Method | Returns | Description |
|--------|---------|-------------|
| `isPending()` | bool | Status is `PENDING` |
| `isSending()` | bool | Status is `SENDING` |
| `isSent()` | bool | Status is `SENT` |
| `isDelivered()` | bool | Status is `DELIVERED` |
| `isFailed()` | bool | Status is `FAILED` |
| `markAsSent()` | void | Sets status, twilio_message_sid, sent_at |
| `markAsDelivered()` | void | Sets status, delivered_at |
| `markAsFailed()` | void | Sets status, failure_reason |

## Write Paths

`SendMessageChunkJob` updates each recipient in the chunk from `pending` to `sent` or `failed`. A sent recipient stores the provider message id and the chunk send time in `sent_at`. A failed recipient stores the failure reason and no provider message id. Recipient updates, broadcast counts and the matching usage-log rows commit in one transaction. A job retry skips recipients that were already `sent` or `failed` before the invocation.

## Update Paths

`DeliveryStatusIngestion` finds the recipient by provider message id when a Meta or Twilio delivery status arrives. The provider message id is the lookup key; the usage-log copy of the same id is the uniquely indexed one.

Transitions move forward only: pending < sending < sent < delivered < read. Failure is terminal and may only replace a recipient whose current status is at most `sent`.

| Provider status | Recipient status | Other changes |
|-----------------|------------------|---------------|
| `sent` | `sent` | — |
| `delivered` | `delivered` | Sets `delivered_at` to the provider event time |
| `read` | `read` | Sets `delivered_at` to the provider event time |
| `failed`, `undelivered`, Twilio `canceled` | `failed` | Sets `failure_reason` to the provider failure reason |

Intermediate Twilio statuses such as `queued`, `accepted` and `scheduled` are ignored because they cannot move delivery forward. Duplicate and out-of-order events change nothing, so a delayed `sent` callback cannot downgrade a delivered or read recipient. An unknown provider message id is logged with the id masked and the callback is still acknowledged.

## Backfill Relationship

The usage-ledger backfill reads recipients that carry a provider message id. It copies the recipient's status, sent time, delivered time and failure reason into the usage log without changing the recipient. A recipient is the historical record of a send; the usage log is the reporting ledger derived from it.

## Recipient Status Flow

```
PENDING → SENDING → SENT → DELIVERED → READ
                ↓
            FAILED
```

Delivery events may skip ahead and never move backwards; a read receipt also implies delivery.

## Migration History

- `2026_02_12_133639` — Initial creation

No migration accompanied the delivery-tracking work; the provider-message-id column already existed.
