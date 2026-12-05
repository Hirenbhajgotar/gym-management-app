<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Enums\WhatsAppUsageLogStatusEnum;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Writes broadcast send outcomes to the WhatsApp usage log.
 *
 * The usage log is the dashboard's source of truth, so every accepted send and
 * every API failure is recorded here. Accepted rows use the provider message id
 * as the idempotency key: Twilio and Meta can both return the same id, but the
 * unique index on `twilio_message_sid` means a duplicate insert is ignored
 * rather than creating a second usage row.
 */
final class BroadcastUsageLedger
{
    private const INSERT_CHUNK_SIZE = 500;

    /**
     * Record a chunk's outcomes in one bulk, idempotent write.
     *
     * @param  array<int, array{recipient_id: int, recipient: string, message_id: string|null}>  $accepted
     * @param  array<int, array{recipient_id: int, recipient: string, error: string}>  $failed
     */
    public function recordChunkOutcomes(
        int $gymId,
        ?int $templateId,
        array $accepted,
        array $failed,
        CarbonInterface $sentAt,
    ): void {
        $now = now()->toDateTimeString();
        $sentAtString = $sentAt->toDateTimeString();
        $rows = [];

        foreach ($accepted as $outcome) {
            $rows[] = [
                'gym_id' => $gymId,
                'whatsapp_template_id' => $templateId,
                'twilio_message_sid' => $outcome['message_id'],
                'recipient' => $outcome['recipient'],
                'credits_used' => 1,
                'twilio_cost' => 0,
                'status' => WhatsAppUsageLogStatusEnum::SENT->value,
                'error_message' => null,
                'sent_at' => $sentAtString,
                'delivered_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($failed as $outcome) {
            $rows[] = [
                'gym_id' => $gymId,
                'whatsapp_template_id' => $templateId,
                'twilio_message_sid' => null,
                'recipient' => $outcome['recipient'],
                'credits_used' => 0,
                'twilio_cost' => 0,
                'status' => WhatsAppUsageLogStatusEnum::FAILED->value,
                'error_message' => $outcome['error'],
                'sent_at' => $sentAtString,
                'delivered_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
            DB::table('whatsapp_usage_logs')->insertOrIgnore($chunk);
        }
    }
}
