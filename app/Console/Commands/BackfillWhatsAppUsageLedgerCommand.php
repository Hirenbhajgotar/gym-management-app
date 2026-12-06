<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppUsageLog;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Adopts broadcast sends that happened before the usage-log ledger existed.
 *
 * A recipient only carries a provider message id once the provider accepted
 * the send, so those rows are the historical send outcomes. The command reports
 * what it would insert by default and writes only under `--execute`. Writes are
 * chunked and idempotent: the unique provider message id means a second run
 * cannot duplicate a row.
 */
class BackfillWhatsAppUsageLedgerCommand extends Command
{
    protected $signature = 'whatsapp:backfill-usage-ledger
        {--execute : Write the missing usage-log rows instead of only reporting them}';

    protected $description = 'Backfill WhatsApp usage-log rows for broadcast recipients that already carry a provider message id';

    public const CHUNK_SIZE = 500;

    public function handle(): int
    {
        $execute = $this->option('execute') === true;

        $eligible = 0;
        $inserted = 0;
        $skipped = 0;

        WhatsAppBroadcastRecipient::query()
            ->with('broadcast:id,gym_id,whatsapp_template_id')
            ->whereNotNull('twilio_message_sid')
            ->where('twilio_message_sid', '!=', '')
            ->chunkById(self::CHUNK_SIZE, function (Collection $recipients) use (&$eligible, &$inserted, &$skipped, $execute): void {
                $counts = $this->backfillChunk($recipients, $execute);

                $eligible += $counts['eligible'];
                $inserted += $counts['inserted'];
                $skipped += $counts['skipped'];
            });

        $this->info($execute
            ? 'WhatsApp usage-log backfill (execute)'
            : 'WhatsApp usage-log backfill (report-only; pass --execute to write)');
        $this->info("Eligible: {$eligible}");
        $this->info("Inserted: {$inserted}");
        $this->info("Skipped: {$skipped}");

        Log::info('WhatsApp usage-log backfill completed', [
            'execute' => $execute,
            'eligible' => $eligible,
            'inserted' => $inserted,
            'skipped' => $skipped,
        ]);

        return self::SUCCESS;
    }

    /**
     * Report (and optionally insert) the missing ledger rows for one chunk.
     *
     * Eligible rows are recipients that carry a provider message id and have no
     * usage log yet. Rows are keyed by provider message id so a duplicate id
     * inside the chunk is skipped rather than reported twice.
     *
     * @param  Collection<int, WhatsAppBroadcastRecipient>  $recipients
     * @return array{eligible: int, inserted: int, skipped: int}
     */
    private function backfillChunk(Collection $recipients, bool $execute): array
    {
        $candidates = [];
        $gymIds = [];
        $skipped = 0;

        foreach ($recipients as $recipient) {
            $providerMessageId = $recipient->twilio_message_sid;

            if (! is_string($providerMessageId) || trim($providerMessageId) === '') {
                continue;
            }

            if (isset($candidates[$providerMessageId])) {
                $skipped++;

                continue;
            }

            // The broadcast foreign key is non-null and cascades on delete, so
            // the eager-loaded parent always exists for a recipient row.
            $broadcast = $recipient->broadcast;

            $candidates[$providerMessageId] = [
                'recipient' => $recipient,
                'broadcast' => $broadcast,
            ];
            $gymIds[$broadcast->gym_id] = true;
        }

        if ($candidates === []) {
            return ['eligible' => 0, 'inserted' => 0, 'skipped' => $skipped];
        }

        $existingMessageIds = WhatsAppUsageLog::query()
            ->whereIn('twilio_message_sid', array_keys($candidates))
            ->whereIn('gym_id', array_keys($gymIds))
            ->get(['twilio_message_sid', 'gym_id'])
            ->mapWithKeys(fn (WhatsAppUsageLog $log): array => [
                $log->gym_id . '|' . $log->twilio_message_sid => true,
            ])
            ->all();

        $rows = [];

        foreach ($candidates as $providerMessageId => $candidate) {
            $gymId = $candidate['broadcast']->gym_id;

            // The existence check is scoped per row: a ledger row for the same
            // provider id in another gym must not suppress this gym's row.
            if (isset($existingMessageIds[$gymId . '|' . $providerMessageId])) {
                $skipped++;

                continue;
            }

            $rows[] = $this->ledgerRow($candidate['recipient'], $candidate['broadcast']);
        }

        $eligible = count($rows);

        if (! $execute || $rows === []) {
            return ['eligible' => $eligible, 'inserted' => 0, 'skipped' => $skipped];
        }

        $inserted = WhatsAppUsageLog::query()->insertOrIgnore($rows);

        // A concurrent writer (or a duplicate provider id already inserted) can
        // consume a row between the existence check and the insert. Count those
        // as skipped so eligible = inserted + skipped stays true.
        $skipped += $eligible - $inserted;

        return ['eligible' => $eligible, 'inserted' => $inserted, 'skipped' => $skipped];
    }

    /**
     * Build the usage-log row for one adopted recipient.
     *
     * The usage log has no `read` status, so a read receipt folds into
     * delivered. The delivered timestamp is copied only when the recipient
     * actually has one; no timestamp is invented for historical rows. A failed
     * recipient carries no accepted send, so it consumes zero credits.
     *
     * @return array<string, mixed>
     */
    private function ledgerRow(WhatsAppBroadcastRecipient $recipient, WhatsAppBroadcast $broadcast): array
    {
        $status = $this->usageLogStatus($recipient->status);
        $now = now()->toDateTimeString();

        return [
            'gym_id' => $broadcast->gym_id,
            'whatsapp_template_id' => $broadcast->whatsapp_template_id,
            'twilio_message_sid' => $recipient->twilio_message_sid,
            'recipient' => $recipient->phone_number,
            'credits_used' => $status === WhatsAppUsageLogStatusEnum::FAILED ? 0 : 1,
            'twilio_cost' => 0,
            'status' => $status->value,
            'error_message' => $status === WhatsAppUsageLogStatusEnum::FAILED ? $recipient->failure_reason : null,
            'sent_at' => $recipient->sent_at?->toDateTimeString(),
            'delivered_at' => $status === WhatsAppUsageLogStatusEnum::DELIVERED
                ? $recipient->delivered_at?->toDateTimeString()
                : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Map the recipient's provider outcome onto the usage-log status vocabulary.
     *
     * A recipient only carries a provider message id after the provider accepted
     * the message, so any status without a failure meaning is adopted as sent.
     */
    private function usageLogStatus(?WhatsAppBroadcastRecipientStatusEnum $status): WhatsAppUsageLogStatusEnum
    {
        return match ($status) {
            WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            WhatsAppBroadcastRecipientStatusEnum::READ => WhatsAppUsageLogStatusEnum::DELIVERED,
            WhatsAppBroadcastRecipientStatusEnum::FAILED => WhatsAppUsageLogStatusEnum::FAILED,
            default => WhatsAppUsageLogStatusEnum::SENT,
        };
    }
}
