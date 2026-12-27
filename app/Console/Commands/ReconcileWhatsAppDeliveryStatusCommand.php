<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppUsageLog;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\TwilioWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use App\Services\WhatsApp\DeliveryStatus;
use App\Services\WhatsApp\DeliveryStatusIngestion;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Opt-in reconciliation for WhatsApp sends whose delivery callback was missed.
 *
 * Reports eligible rows by default and writes only with `--execute`. Every
 * transition goes through DeliveryStatusIngestion so the usage log and the
 * broadcast recipient stay aligned. There is no scheduled execution, polling
 * or message sending. Standard Twilio status callbacks still omit a timestamp
 * and fall back to processing time for delivered_at; this command records that
 * existing contract without changing it.
 */
final class ReconcileWhatsAppDeliveryStatusCommand extends Command
{
    protected $signature = 'whatsapp:reconcile-delivery-status
        {--execute : Apply fetched delivery statuses instead of only reporting them}
        {--gym= : Restrict reconciliation to one gym id}
        {--since= : Only consider usage-log rows sent at or after this date/time}
        {--limit= : Maximum number of eligible usage-log rows to inspect}';

    protected $description = 'Reconcile WhatsApp delivery status for sent usage-log rows with the gym provider';

    public function handle(): int
    {
        $execute = $this->option('execute') === true;
        $gymId = $this->parsePositiveIntOption('gym');

        if ($gymId === false) {
            return self::FAILURE;
        }

        $since = $this->parseSinceOption();

        if ($since === false) {
            return self::FAILURE;
        }

        $limit = $this->parsePositiveIntOption('limit');

        if ($limit === false) {
            return self::FAILURE;
        }

        $baseQuery = $this->baseQuery($gymId, $since);
        $eligibleRows = $this->eligibleRows($baseQuery, $limit);
        $missingIdRows = $this->missingProviderIdRows($baseQuery, $limit);

        $eligible = $eligibleRows->count();
        $changed = 0;
        $unchanged = 0;
        $skipped = $missingIdRows->count();

        $this->logMissingProviderIdRows($missingIdRows);

        if ($execute) {
            $counts = $this->reconcileRows($eligibleRows);
            $changed = $counts['changed'];
            $unchanged = $counts['unchanged'];
            $skipped += $counts['skipped'];
        }

        $this->info($execute
            ? 'WhatsApp delivery-status reconciliation (execute)'
            : 'WhatsApp delivery-status reconciliation (report-only; pass --execute to apply)');
        $this->info("Eligible: {$eligible}");
        $this->info("Changed: {$changed}");
        $this->info("Unchanged: {$unchanged}");
        $this->info("Skipped: {$skipped}");

        Log::info('WhatsApp delivery-status reconciliation completed', [
            'execute' => $execute,
            'eligible' => $eligible,
            'changed' => $changed,
            'unchanged' => $unchanged,
            'skipped' => $skipped,
        ]);

        return self::SUCCESS;
    }

    private function parsePositiveIntOption(string $name): int|null|false
    {
        $value = $this->option($name);

        if ($value === null || $value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value <= 0) {
            $this->error("The --{$name} option must be a positive integer.");

            return false;
        }

        return (int) $value;
    }

    private function parseSinceOption(): CarbonInterface|null|false
    {
        $value = $this->option('since');

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            $this->error('The --since option must be a valid date or date/time.');

            return false;
        }
    }

    /**
     * @return Builder<WhatsAppUsageLog>
     */
    private function baseQuery(?int $gymId, ?CarbonInterface $since): Builder
    {
        $query = WhatsAppUsageLog::query()
            ->where('status', WhatsAppUsageLogStatusEnum::SENT->value);

        if ($gymId !== null) {
            $query->where('gym_id', $gymId);
        }

        if ($since !== null) {
            $query->where('sent_at', '>=', $since);
        }

        return $query;
    }

    /**
     * @param  Builder<WhatsAppUsageLog>  $baseQuery
     * @return Collection<int, WhatsAppUsageLog>
     */
    private function eligibleRows(Builder $baseQuery, ?int $limit): Collection
    {
        $query = (clone $baseQuery)
            ->whereNotNull('twilio_message_sid')
            ->whereRaw("TRIM(twilio_message_sid) <> ''")
            ->orderBy('sent_at')
            ->orderBy('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * @param  Builder<WhatsAppUsageLog>  $baseQuery
     * @return Collection<int, WhatsAppUsageLog>
     */
    private function missingProviderIdRows(Builder $baseQuery, ?int $limit): Collection
    {
        $query = (clone $baseQuery)
            ->where(function (Builder $query): void {
                $query->whereNull('twilio_message_sid')
                    ->orWhereRaw("TRIM(twilio_message_sid) = ''");
            })
            ->orderBy('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, WhatsAppUsageLog>  $rows
     */
    private function logMissingProviderIdRows(Collection $rows): void
    {
        foreach ($rows as $row) {
            Log::warning('WhatsApp delivery status reconciliation skipped', [
                'gym_id' => $row->gym_id,
                'message_id' => null,
                'status' => null,
                'current_status' => $row->status?->value,
                'changed' => false,
                'outcome' => 'skipped',
                'reason' => 'missing_provider_message_id',
            ]);
        }
    }

    /**
     * @param  Collection<int, WhatsAppUsageLog>  $rows
     * @return array{changed: int, unchanged: int, skipped: int}
     */
    private function reconcileRows(Collection $rows): array
    {
        $changed = 0;
        $unchanged = 0;
        $skipped = 0;
        $ingestion = resolve(DeliveryStatusIngestion::class);

        /** @var array<int, MetaWhatsAppProvider|TwilioWhatsAppProvider> $providers */
        $providers = [];

        foreach ($rows as $usageLog) {
            $messageId = (string) $usageLog->twilio_message_sid;
            $gymId = (int) $usageLog->gym_id;

            try {
                $providers[$gymId] ??= $this->providerForGym($gymId);
                $result = $providers[$gymId]->getMessageStatus($messageId);
            } catch (Throwable $exception) {
                $skipped++;
                $this->logSkipped($usageLog, $messageId, null, 'provider_api_error', $exception->getMessage());

                continue;
            }

            if (! is_array($result) || ($result['success'] ?? false) !== true) {
                $skipped++;
                $statusCode = is_array($result) && is_int($result['status'] ?? null)
                    ? $result['status']
                    : null;
                $reason = $statusCode === 404 ? 'unknown_message_id' : 'provider_api_error';
                $error = is_array($result) && is_string($result['error'] ?? null)
                    ? $result['error']
                    : null;
                $this->logSkipped($usageLog, $messageId, null, $reason, $error, null, $statusCode);

                continue;
            }

            $providerStatus = $this->extractProviderStatus($result);

            if ($providerStatus === null) {
                $skipped++;
                $this->logSkipped($usageLog, $messageId, null, 'blank_provider_status');

                continue;
            }

            if (DeliveryStatus::fromProviderStatus($providerStatus) === null) {
                $skipped++;
                $this->logSkipped(
                    $usageLog,
                    $messageId,
                    WhatsAppSanitizer::sanitizeError(
                        $this->normaliseStatusForLog($providerStatus),
                        [$messageId, (string) $usageLog->recipient],
                    ),
                    'unsupported_status',
                );

                continue;
            }

            $fresh = $usageLog->fresh();

            if ($fresh === null || $fresh->status !== WhatsAppUsageLogStatusEnum::SENT) {
                $skipped++;
                $this->logSkipped(
                    $usageLog,
                    $messageId,
                    $this->normaliseStatusForLog($providerStatus),
                    'terminal_status',
                    null,
                    $fresh?->status?->value,
                );

                continue;
            }

            $applied = $ingestion->applyStatus(
                providerMessageId: $messageId,
                providerStatus: $providerStatus,
                occurredAt: $this->extractEventTime($result),
                failureReason: $this->extractFailureReason($result),
                gymId: $gymId,
            );

            if ($applied) {
                $changed++;

                continue;
            }

            $unchanged++;
        }

        return ['changed' => $changed, 'unchanged' => $unchanged, 'skipped' => $skipped];
    }

    private function providerForGym(int $gymId): MetaWhatsAppProvider|TwilioWhatsAppProvider
    {
        $providerType = WhatsAppProviderFactory::getProviderForGym($gymId);

        return WhatsAppProviderFactory::create($gymId, providerType: $providerType);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function extractProviderStatus(array $result): ?string
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $status = $result['status'] ?? $data['status'] ?? null;

        if (! is_string($status) || trim($status) === '') {
            return null;
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function extractEventTime(array $result): ?CarbonInterface
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];

        foreach (['timestamp', 'event_timestamp', 'date_updated', 'dateUpdated', 'updated_at', 'delivered_at'] as $key) {
            $value = $result[$key] ?? $data[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            try {
                if (is_numeric($value)) {
                    $timestamp = (int) $value;

                    if ($timestamp <= 0) {
                        continue;
                    }

                    return Carbon::createFromTimestamp($timestamp);
                }

                if (is_string($value) && trim($value) !== '') {
                    return Carbon::parse($value);
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function extractFailureReason(array $result): ?string
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $code = $data['error_code'] ?? $result['error_code'] ?? null;
        $message = $data['error_message'] ?? $result['error_message'] ?? null;
        $errors = $data['errors'] ?? $result['errors'] ?? null;

        if (is_array($errors) && isset($errors[0]) && is_array($errors[0])) {
            $firstError = $errors[0];
            $code ??= $firstError['code'] ?? null;
            $message ??= $firstError['title'] ?? $firstError['message'] ?? null;

            if (! is_string($message) && isset($firstError['error_data']) && is_array($firstError['error_data'])) {
                $message = $firstError['error_data']['details'] ?? null;
            }
        }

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

    private function normaliseStatusForLog(string $status): string
    {
        return strtolower(trim($status));
    }

    private function logSkipped(
        WhatsAppUsageLog $usageLog,
        string $messageId,
        ?string $providerStatus,
        string $reason,
        ?string $error = null,
        ?string $currentStatus = null,
        ?int $statusCode = null,
    ): void {
        $context = [
            'gym_id' => $usageLog->gym_id,
            'message_id' => WhatsAppSanitizer::maskMessageId($messageId),
            'status' => $providerStatus,
            'current_status' => $currentStatus ?? $usageLog->status?->value,
            'changed' => false,
            'outcome' => 'skipped',
            'reason' => $reason,
        ];

        if ($statusCode !== null) {
            $context['status_code'] = $statusCode;
        }

        if ($error !== null && trim($error) !== '') {
            $context['error'] = WhatsAppSanitizer::sanitizeError(
                $error,
                [$messageId, (string) $usageLog->recipient],
            );
        }

        Log::warning('WhatsApp delivery status reconciliation skipped', $context);
    }
}
