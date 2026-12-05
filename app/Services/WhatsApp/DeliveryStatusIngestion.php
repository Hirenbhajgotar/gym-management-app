<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppUsageLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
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

                    if ($this->applyMetaStatus($status)) {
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
     * Twilio reports the same status vocabulary through a flat form payload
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
        $messageSid = $payload['MessageSid'] ?? $payload['SmsSid'] ?? null;
        $providerStatus = $payload['MessageStatus'] ?? $payload['SmsStatus'] ?? null;

        if (! is_string($messageSid) || trim($messageSid) === '' || ! is_string($providerStatus) || trim($providerStatus) === '') {
            Log::warning('WhatsApp delivery status: Twilio callback missing MessageSid or MessageStatus');

            return false;
        }

        $providerStatus = strtolower(trim($providerStatus));
        $normalisedStatus = $this->normaliseTwilioStatus($providerStatus);

        if ($normalisedStatus === null) {
            Log::info('WhatsApp delivery status: Twilio intermediate status ignored', [
                'message_id' => $this->maskMessageId($messageSid),
                'status' => $providerStatus,
            ]);

            return false;
        }

        return $this->applyStatus(
            providerMessageId: $messageSid,
            providerStatus: $normalisedStatus,
            occurredAt: $this->resolveTwilioEventTime($payload),
            failureReason: $this->extractTwilioFailureReason($payload),
        );
    }

    /**
     * Apply one provider status to the recipient and usage log that carry the
     * provider message id.
     *
     * @param  string  $providerStatus  Raw provider status (sent, delivered, read, failed, undelivered)
     * @param  CarbonInterface|null  $occurredAt  Provider event time, or null to use now()
     * @param  string|null  $failureReason  Sanitised failure reason for the failure statuses
     * @return bool True when at least one persisted row was updated
     */
    public function applyStatus(
        string $providerMessageId,
        string $providerStatus,
        ?CarbonInterface $occurredAt = null,
        ?string $failureReason = null,
    ): bool {
        $providerStatus = strtolower(trim($providerStatus));

        if (! $this->isSupportedStatus($providerStatus)) {
            Log::warning('WhatsApp delivery status: unsupported status', [
                'message_id' => $this->maskMessageId($providerMessageId),
                'status' => $providerStatus,
            ]);

            return false;
        }

        $occurredAt ??= now();

        $recipientResult = $this->applyToRecipient($providerMessageId, $providerStatus, $occurredAt, $failureReason);
        $usageLogResult = $this->applyToUsageLog($providerMessageId, $providerStatus, $occurredAt, $failureReason);

        if ($recipientResult === null && $usageLogResult === null) {
            Log::warning('WhatsApp delivery status: unknown provider message id', [
                'message_id' => $this->maskMessageId($providerMessageId),
                'status' => $providerStatus,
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
            'message_id' => $this->maskMessageId($providerMessageId),
            'status' => $providerStatus,
            'recipient_updated' => $recipientUpdated,
            'usage_log_updated' => $usageLogUpdated,
        ]);

        return true;
    }

    /**
     * @param  array<mixed, mixed>  $status
     */
    private function applyMetaStatus(array $status): bool
    {
        $messageId = $status['id'] ?? null;
        $providerStatus = $status['status'] ?? null;

        if (! is_string($messageId) || trim($messageId) === '' || ! is_string($providerStatus) || trim($providerStatus) === '') {
            Log::warning('WhatsApp delivery status: status entry missing id or status');

            return false;
        }

        $providerStatus = strtolower(trim($providerStatus));

        return $this->applyStatus(
            providerMessageId: $messageId,
            providerStatus: $providerStatus,
            occurredAt: $this->resolveEventTime($status['timestamp'] ?? null),
            failureReason: $this->extractFailureReason($providerStatus, $status['errors'] ?? null),
        );
    }

    /**
     * Map a raw Twilio message status onto the shared provider vocabulary.
     *
     * `canceled` is a terminal failure. The intermediate delivery statuses
     * (`queued`, `accepted`, `scheduled`, `sending`, `receiving`) deliberately
     * return null: they carry no forward delivery meaning and would otherwise
     * downgrade a recipient that is already sent.
     */
    private function normaliseTwilioStatus(string $status): ?string
    {
        return match ($status) {
            'sent', 'delivered', 'read', 'failed', 'undelivered' => $status,
            'canceled' => 'failed',
            default => null,
        };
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

    /**
     * @return bool|null True when updated, false when unchanged, null when not found
     */
    private function applyToRecipient(
        string $providerMessageId,
        string $providerStatus,
        CarbonInterface $occurredAt,
        ?string $failureReason,
    ): ?bool {
        $recipient = WhatsAppBroadcastRecipient::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->first();

        if ($recipient === null) {
            return null;
        }

        $currentStatus = $recipient->status?->value;

        if (! $this->recipientShouldApply($currentStatus, $providerStatus)) {
            return false;
        }

        $targetStatus = $this->recipientTargetStatus($providerStatus);

        if ($targetStatus === null) {
            return false;
        }

        $attributes = ['status' => $targetStatus];

        if (in_array($providerStatus, ['delivered', 'read'], true)) {
            $attributes['delivered_at'] = $occurredAt;
        }

        if (in_array($providerStatus, ['failed', 'undelivered'], true)) {
            $attributes['failure_reason'] = $failureReason ?? $this->defaultFailureReason($providerStatus);
        }

        $recipient->update($attributes);

        return true;
    }

    /**
     * @return bool|null True when updated, false when unchanged, null when not found
     */
    private function applyToUsageLog(
        string $providerMessageId,
        string $providerStatus,
        CarbonInterface $occurredAt,
        ?string $failureReason,
    ): ?bool {
        $usageLog = WhatsAppUsageLog::query()
            ->where('twilio_message_sid', $providerMessageId)
            ->first();

        if ($usageLog === null) {
            return null;
        }

        $currentStatus = $usageLog->status?->value;

        if (! $this->usageLogShouldApply($currentStatus, $providerStatus)) {
            return false;
        }

        $targetStatus = $this->usageLogTargetStatus($providerStatus);

        if ($targetStatus === null) {
            return false;
        }

        $attributes = ['status' => $targetStatus];

        if (in_array($providerStatus, ['delivered', 'read'], true)) {
            $attributes['delivered_at'] = $occurredAt;
        }

        if (in_array($providerStatus, ['failed', 'undelivered'], true)) {
            $attributes['error_message'] = $failureReason ?? $this->defaultFailureReason($providerStatus);
        }

        $usageLog->update($attributes);

        return true;
    }

    private function recipientShouldApply(?string $currentStatus, string $providerStatus): bool
    {
        $currentRank = $this->rank(self::RECIPIENT_RANKS, $currentStatus) ?? 0;
        $targetRank = $this->rank(self::RECIPIENT_RANKS, $this->recipientTargetStatus($providerStatus)?->value);

        if ($targetRank === null) {
            return false;
        }

        if (in_array($providerStatus, ['failed', 'undelivered'], true)) {
            // Failure is terminal: it may replace a message that is at most sent,
            // but never a delivered/read/failed one.
            return $currentRank <= self::MAX_SENT_RANK;
        }

        return $targetRank > $currentRank;
    }

    private function usageLogShouldApply(?string $currentStatus, string $providerStatus): bool
    {
        $currentRank = $this->rank(self::USAGE_LOG_RANKS, $currentStatus) ?? 0;
        $targetRank = $this->rank(self::USAGE_LOG_RANKS, $this->usageLogTargetStatus($providerStatus)?->value);

        if ($targetRank === null) {
            return false;
        }

        if (in_array($providerStatus, ['failed', 'undelivered'], true)) {
            return $currentRank <= self::MAX_SENT_RANK;
        }

        return $targetRank > $currentRank;
    }

    private function recipientTargetStatus(string $providerStatus): ?WhatsAppBroadcastRecipientStatusEnum
    {
        return match ($providerStatus) {
            'sent' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'delivered' => WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            'read' => WhatsAppBroadcastRecipientStatusEnum::READ,
            'failed', 'undelivered' => WhatsAppBroadcastRecipientStatusEnum::FAILED,
            default => null,
        };
    }

    private function usageLogTargetStatus(string $providerStatus): ?WhatsAppUsageLogStatusEnum
    {
        return match ($providerStatus) {
            'sent' => WhatsAppUsageLogStatusEnum::SENT,
            'delivered', 'read' => WhatsAppUsageLogStatusEnum::DELIVERED,
            'failed', 'undelivered' => WhatsAppUsageLogStatusEnum::FAILED,
            default => null,
        };
    }

    private function isSupportedStatus(string $providerStatus): bool
    {
        return in_array($providerStatus, ['sent', 'delivered', 'read', 'failed', 'undelivered'], true);
    }

    /**
     * @param  array<string, int>  $ranks
     */
    private function rank(array $ranks, ?string $status): ?int
    {
        if ($status === null) {
            return null;
        }

        return $ranks[$status] ?? null;
    }

    private function resolveEventTime(mixed $timestamp): CarbonInterface
    {
        if (is_numeric($timestamp) && (int) $timestamp > 0) {
            return Carbon::createFromTimestamp((int) $timestamp);
        }

        return now();
    }

    private function extractFailureReason(string $providerStatus, mixed $errors): ?string
    {
        if (! in_array($providerStatus, ['failed', 'undelivered'], true)) {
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

        return WhatsAppSanitizer::sanitizeError($reason ?? $this->defaultFailureReason($providerStatus));
    }

    private function defaultFailureReason(string $providerStatus): string
    {
        return $providerStatus === 'undelivered' ? 'Message undelivered' : 'Message delivery failed';
    }

    private function maskMessageId(string $providerMessageId): string
    {
        $length = strlen($providerMessageId);

        if ($length <= 8) {
            return str_repeat('*', $length);
        }

        return substr($providerMessageId, 0, 4)
            . str_repeat('*', $length - 8)
            . substr($providerMessageId, -4);
    }

    /**
     * Ask for one coalesced dashboard refresh for the gym that owns the row.
     *
     * Only usage-log changes affect the dashboard statistics, so a
     * recipient-only update does not request a publish. The publisher's unique
     * job collapses a callback batch into one broadcast per gym.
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
