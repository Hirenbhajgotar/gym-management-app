<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppDeliveryAuditOutcomeEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppUsageLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies provider delivery-status callbacks to the broadcast recipient and
 * the matching usage-log row.
 *
 * Both WhatsApp providers report delivery through different payload shapes but
 * the same status vocabulary. This service owns that mapping and the ordering
 * rules so Meta, Twilio and any future provider cannot drift apart:
 *
 *  - recipient: sent, delivered, read, failed/undelivered
 *  - usage log: sent, delivered (read folds into delivered), failed/undelivered
 *  - state only moves forward; duplicate and out-of-order events are ignored
 *  - failure is terminal and only replaces a recipient at most `sent`
 */
final class DeliveryStatusIngestion
{
    /**
     * Ordering rank for recipient statuses. `failed` is terminal and ranks above
     * `read` so a late success callback can never resurrect a failed message;
     * the failure branch has its own narrower guard.
     *
     * @var array<string, int>
     */
    private const RECIPIENT_RANKS = [
        WhatsAppBroadcastRecipientStatusEnum::PENDING->value => 0,
        WhatsAppBroadcastRecipientStatusEnum::SENDING->value => 1,
        WhatsAppBroadcastRecipientStatusEnum::SENT->value => 2,
        WhatsAppBroadcastRecipientStatusEnum::DELIVERED->value => 3,
        WhatsAppBroadcastRecipientStatusEnum::READ->value => 4,
        WhatsAppBroadcastRecipientStatusEnum::FAILED->value => 5,
    ];

    /**
     * Ordering rank for usage-log statuses. `read` is absent because the usage
     * log folds a read receipt into `delivered`.
     *
     * @var array<string, int>
     */
    private const USAGE_LOG_RANKS = [
        WhatsAppUsageLogStatusEnum::QUEUED->value => 0,
        WhatsAppUsageLogStatusEnum::SENDING->value => 1,
        WhatsAppUsageLogStatusEnum::SENT->value => 2,
        WhatsAppUsageLogStatusEnum::DELIVERED->value => 3,
        WhatsAppUsageLogStatusEnum::FAILED->value => 5,
        WhatsAppUsageLogStatusEnum::UNDELIVERED->value => 5,
    ];

    private const MAX_SENT_RANK = 2;

    /**
     * Ingest a Meta WhatsApp webhook envelope.
     *
     * Normalises `entry` -> `changes` -> `field: messages` -> `value.statuses`.
     *
     * @param  array<string, mixed>  $payload
     * @return int Number of status entries that changed persisted state
     */
    public function ingestMetaEnvelope(array $payload): int
    {
        $applied = 0;

        $entries = $payload['entry'] ?? [];

        if (! is_array($entries)) {
            return 0;
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $gymId = $this->resolveGymIdForWaba($entry['id'] ?? null);

            $changes = $entry['changes'] ?? [];

            if (! is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (! is_array($value)) {
                    continue;
                }

                $statuses = $value['statuses'] ?? [];

                if (! is_array($statuses)) {
                    continue;
                }

                foreach ($statuses as $status) {
                    if (! is_array($status)) {
                        continue;
                    }

                    if ($this->applyMetaStatus($status, $gymId)) {
                        $applied++;
                    }
                }
            }
        }

        return $applied;
    }

    /**
     * Ingest one Twilio status callback form.
     *
     * Twilio reports WhatsApp delivery through a flat form payload
     * (`MessageSid`, `MessageStatus`, `ErrorCode`, `ErrorMessage`). Only the
     * statuses that carry delivery meaning are normalised; intermediate states
     * such as `queued` or `accepted` have no persisted counterpart and are
     * ignored so they cannot move state backwards.
     *
     * @param  array<string, mixed>  $payload
     * @return bool True when at least one persisted row was updated
     */
    public function ingestTwilioCallback(array $payload): bool
    {
        $messageSid = $payload['MessageSid'] ?? null;
        $providerStatus = $payload['MessageStatus'] ?? null;

        if (! is_string($messageSid) || trim($messageSid) === '' || ! is_string($providerStatus) || trim($providerStatus) === '') {
            Log::warning('WhatsApp delivery status: Twilio callback missing MessageSid or MessageStatus');

            return false;
        }

        $normalisedStatus = $this->normaliseTwilioStatus($providerStatus);

        if ($normalisedStatus === null) {
            Log::info('WhatsApp delivery status: Twilio intermediate status ignored', [
                'message_id' => WhatsAppSanitizer::maskMessageId($messageSid),
                'status' => strtolower(trim($providerStatus)),
            ]);

            return false;
        }

        return $this->applyStatus(
            providerMessageId: $messageSid,
            providerStatus: $normalisedStatus->value,
            occurredAt: $this->resolveTwilioEventTime($payload),
            failureReason: $this->extractTwilioFailureReason($payload),
        );
    }

    /**
     * Apply one provider status to the recipient and usage log that carry the
     * provider message id.
     *
     * Both writes commit in one transaction so the recipient and ledger copies
     * cannot diverge, and the realtime publish is requested only after commit.
     * Each accepted status emits one structured audit entry carrying the gym,
     * the masked provider message id, the status and the applied/unchanged/
     * unmatched outcome; it never includes the raw payload, phone numbers,
     * secrets or an unmasked message id.
     *
     * @param  string  $providerStatus  Provider status (sent, delivered, read, failed, undelivered), case and whitespace tolerant
     * @param  CarbonInterface|null  $occurredAt  Provider event time, or null to use now()
     * @param  string|null  $failureReason  Sanitised failure reason for the failure statuses
     * @param  int|null  $gymId  Tenant from the signed callback, used when no row carries the message id
     * @return bool True when at least one persisted row was updated
     */
    public function applyStatus(
        string $providerMessageId,
        string $providerStatus,
        ?CarbonInterface $occurredAt = null,
        ?string $failureReason = null,
        ?int $gymId = null,
    ): bool {
        $status = DeliveryStatus::fromProviderStatus($providerStatus);

        if ($status === null) {
            Log::warning('WhatsApp delivery status: unsupported status', [
                'message_id' => WhatsAppSanitizer::maskMessageId($providerMessageId),
                'status' => strtolower(trim($providerStatus)),
            ]);

            return false;
        }

        $occurredAt ??= now();

        /** @var array{0: bool|null, 1: bool|null} $results */
        $results = DB::transaction(function () use ($providerMessageId, $status, $occurredAt, $failureReason): array {
            $recipient = $this->lockRecipient($providerMessageId);
            $usageLog = $this->lockUsageLog($providerMessageId);

            return [
                $this->applyToRecipient($recipient, $status, $occurredAt, $failureReason),
                $this->applyToUsageLog($usageLog, $status, $occurredAt, $failureReason),
            ];
        });

        [$recipientResult, $usageLogResult] = $results;

        $outcome = match (true) {
            $recipientResult === null && $usageLogResult === null => WhatsAppDeliveryAuditOutcomeEnum::UNMATCHED,
            $recipientResult === true || $usageLogResult === true => WhatsAppDeliveryAuditOutcomeEnum::APPLIED,
            default => WhatsAppDeliveryAuditOutcomeEnum::UNCHANGED,
        };

        Log::info('WhatsApp delivery status audit', [
            'gym_id' => $this->resolveGymIdFromMessage($providerMessageId) ?? $gymId,
            'message_id' => WhatsAppSanitizer::maskMessageId($providerMessageId),
            'status' => $status->value,
            'outcome' => $outcome->value,
        ]);

        if ($recipientResult === null && $usageLogResult === null) {
            Log::warning('WhatsApp delivery status: unknown provider message id', [
                'message_id' => WhatsAppSanitizer::maskMessageId($providerMessageId),
                'status' => $status->value,
            ]);

            return false;
        }

        $recipientUpdated = $recipientResult === true;
        $usageLogUpdated = $usageLogResult === true;

        if (! $recipientUpdated && ! $usageLogUpdated) {
            // Duplicate or out-of-order event: the id is known but state already
            // reflects this or a later status, so there is nothing to change.
            return false;
        }

        if ($usageLogUpdated) {
            $this->requestStatsPublish($providerMessageId);
        }

        Log::info('WhatsApp delivery status applied', [
            'message_id' => WhatsAppSanitizer::maskMessageId($providerMessageId),
            'status' => $status->value,
            'recipient_updated' => $recipientUpdated,
            'usage_log_updated' => $usageLogUpdated,
        ]);

        return true;
    }

    /**
     * @param  array<mixed, mixed>  $status
     */
    private function applyMetaStatus(array $status, ?int $gymId = null): bool
    {
        $messageId = $status['id'] ?? null;
        $providerStatus = $status['status'] ?? null;

        if (! is_string($messageId) || trim($messageId) === '' || ! is_string($providerStatus) || trim($providerStatus) === '') {
            Log::warning('WhatsApp delivery status: status entry missing id or status');

            return false;
        }

        $normalisedStatus = DeliveryStatus::fromProviderStatus($providerStatus);

        if ($normalisedStatus === null) {
            Log::warning('WhatsApp delivery status: unsupported status', [
                'message_id' => WhatsAppSanitizer::maskMessageId($messageId),
                'status' => strtolower(trim($providerStatus)),
            ]);

            return false;
        }

        return $this->applyStatus(
            providerMessageId: $messageId,
            providerStatus: $normalisedStatus->value,
            occurredAt: $this->resolveEventTime($status['timestamp'] ?? null),
            failureReason: $this->extractFailureReason(
                $normalisedStatus,
                $status['errors'] ?? null,
            ),
            gymId: $gymId,
        );
    }

    /**
     * Map a raw Twilio message status onto the shared delivery vocabulary.
     *
     * The intermediate statuses (`queued`, `accepted`, `scheduled`, `sending`,
     * `receiving`) deliberately return null: they carry no forward delivery
     * meaning and would otherwise downgrade a recipient that is already sent.
     * Twilio only emits `canceled` for scheduled Messaging Service messages;
     * this app never schedules WhatsApp sends, so it has no delivery meaning.
     */
    private function normaliseTwilioStatus(string $status): ?DeliveryStatus
    {
        return DeliveryStatus::fromProviderStatus($status);
    }

    /**
     * Resolve the provider event time from a Twilio callback, falling back to
     * now() because Twilio does not require a timestamp on status callbacks.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveTwilioEventTime(array $payload): CarbonInterface
    {
        foreach (['Timestamp', 'EventTimestamp', 'DateCreated'] as $key) {
            $value = $payload[$key] ?? null;

            if (is_numeric($value) && (int) $value > 0) {
                return Carbon::createFromTimestamp((int) $value);
            }

            if (is_string($value) && trim($value) !== '') {
                try {
                    return Carbon::parse($value);
                } catch (Throwable) {
                    // Fall through to the next candidate.
                }
            }
        }

        return now();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractTwilioFailureReason(array $payload): ?string
    {
        $code = $payload['ErrorCode'] ?? null;
        $message = $payload['ErrorMessage'] ?? null;

        $code = is_scalar($code) && (string) $code !== '' && (string) $code !== '0'
            ? (string) $code
            : null;

        $message = is_string($message) && trim($message) !== ''
            ? trim($message)
            : null;

        if ($code === null && $message === null) {
            return null;
        }

        $reason = match (true) {
            $code !== null && $message !== null => "{$code}: {$message}",
            $message !== null => $message,
            default => "Error {$code}",
        };

        return WhatsAppSanitizer::sanitizeError($reason);
    }

    private function lockRecipient(string $providerMessageId): ?WhatsAppBroadcastRecipient
    {
        return WhatsAppBroadcastRecipient::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->lockForUpdate()
            ->first();
    }

    private function lockUsageLog(string $providerMessageId): ?WhatsAppUsageLog
    {
        return WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @return bool|null True when updated, false when unchanged, null when not found
     */
    private function applyToRecipient(
        ?WhatsAppBroadcastRecipient $recipient,
        DeliveryStatus $status,
        CarbonInterface $occurredAt,
        ?string $failureReason,
    ): ?bool {
        if ($recipient === null) {
            return null;
        }

        $targetStatus = $status->recipientStatus();

        if (! $this->shouldApply(
            $recipient->status?->value,
            $targetStatus->value,
            $status,
            self::RECIPIENT_RANKS,
        )) {
            return false;
        }

        $attributes = ['status' => $targetStatus];

        if ($status->isDeliveredOrRead()) {
            $attributes['delivered_at'] = $occurredAt;
        }

        if ($status->isFailure()) {
            $attributes['failure_reason'] = $failureReason ?? $this->defaultFailureReason($status);
        }

        $recipient->update($attributes);

        return true;
    }

    /**
     * @return bool|null True when updated, false when unchanged, null when not found
     */
    private function applyToUsageLog(
        ?WhatsAppUsageLog $usageLog,
        DeliveryStatus $status,
        CarbonInterface $occurredAt,
        ?string $failureReason,
    ): ?bool {
        if ($usageLog === null) {
            return null;
        }

        $targetStatus = $status->usageLogStatus();

        if (! $this->shouldApply(
            $usageLog->status?->value,
            $targetStatus->value,
            $status,
            self::USAGE_LOG_RANKS,
        )) {
            return false;
        }

        $attributes = ['status' => $targetStatus];

        if ($status->isDeliveredOrRead()) {
            $attributes['delivered_at'] = $occurredAt;
        }

        if ($status->isFailure()) {
            $attributes['error_message'] = $failureReason ?? $this->defaultFailureReason($status);
        }

        $usageLog->update($attributes);

        return true;
    }

    /**
     * Shared ordering rule for both write targets.
     *
     * A normal status may only move the row to a higher rank. A failure is
     * terminal and may only replace a row that is at most `sent`, so it can
     * never overwrite a delivered/read/failed state.
     *
     * @param  array<string, int>  $ranks
     */
    private function shouldApply(
        ?string $currentStatus,
        string $targetStatus,
        DeliveryStatus $status,
        array $ranks,
    ): bool {
        $currentRank = $ranks[$currentStatus] ?? 0;

        if ($status->isFailure()) {
            return $currentRank <= self::MAX_SENT_RANK;
        }

        $targetRank = $ranks[$targetStatus] ?? null;

        return $targetRank !== null && $targetRank > $currentRank;
    }

    private function resolveEventTime(mixed $timestamp): CarbonInterface
    {
        if (is_numeric($timestamp) && (int) $timestamp > 0) {
            return Carbon::createFromTimestamp((int) $timestamp);
        }

        return now();
    }

    /**
     * The gym that owns a provider message id, when a recipient or usage log
     * carries it. Delivery callbacks have no tenant context of their own, so
     * this is the authoritative source for matched callbacks (ADR-0022).
     */
    private function resolveGymIdFromMessage(string $providerMessageId): ?int
    {
        $gymId = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->value('gym_id');

        if (is_numeric($gymId)) {
            return (int) $gymId;
        }

        $recipientGymId = WhatsAppBroadcastRecipient::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->with('broadcast:id,gym_id')
            ->first()?->broadcast?->gym_id;

        return is_numeric($recipientGymId) ? (int) $recipientGymId : null;
    }

    /**
     * The gym behind a signed Meta envelope's WABA id. Used only for callbacks
     * whose provider message id cannot be matched to a persisted row.
     */
    private function resolveGymIdForWaba(mixed $wabaId): ?int
    {
        if (! is_string($wabaId) || trim($wabaId) === '') {
            return null;
        }

        $gymId = WhatsAppAccount::query()
            ->where('waba_id', $wabaId)
            ->value('gym_id');

        return is_numeric($gymId) ? (int) $gymId : null;
    }

    private function extractFailureReason(?DeliveryStatus $status, mixed $errors): ?string
    {
        if ($status === null || ! $status->isFailure()) {
            return null;
        }

        $reason = null;

        if (is_array($errors) && isset($errors[0]) && is_array($errors[0])) {
            $firstError = $errors[0];
            $code = $firstError['code'] ?? null;
            $message = $firstError['title'] ?? $firstError['message'] ?? null;

            if (! is_string($message) && isset($firstError['error_data']) && is_array($firstError['error_data'])) {
                $message = $firstError['error_data']['details'] ?? null;
            }

            if (is_string($message) && trim($message) !== '') {
                $reason = is_scalar($code) && (string) $code !== ''
                    ? "{$code}: {$message}"
                    : $message;
            }
        }

        return WhatsAppSanitizer::sanitizeError($reason ?? $this->defaultFailureReason($status));
    }

    private function defaultFailureReason(DeliveryStatus $status): string
    {
        return $status === DeliveryStatus::UNDELIVERED ? 'Message undelivered' : 'Message delivery failed';
    }

    /**
     * Ask for one coalesced dashboard refresh for the gym that owns the row.
     *
     * Only usage-log changes affect the dashboard statistics, so a
     * recipient-only update does not request a publish. The publisher's unique
     * job collapses a callback batch into one broadcast per gym. This runs
     * after the dual write commits.
     */
    private function requestStatsPublish(string $providerMessageId): void
    {
        $gymId = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->value('gym_id');

        if (is_numeric($gymId)) {
            resolve(WhatsAppStatsPublisher::class)->request((int) $gymId);
        }
    }
}
