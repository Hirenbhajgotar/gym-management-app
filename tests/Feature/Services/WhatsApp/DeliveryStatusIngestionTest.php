<?php

declare(strict_types=1);

namespace Tests\Feature\Services\WhatsApp;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use App\Services\WhatsApp\DeliveryStatusIngestion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class DeliveryStatusIngestionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const FIRST_EVENT_TIMESTAMP = 1767225600;

    private const SECOND_EVENT_TIMESTAMP = 1767226200;

    #[Test]
    public function a_usage_log_failure_rolls_back_the_recipient_update(): void
    {
        $gym = Gym::factory()->create();
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
        ]);

        $recipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => 'SMatomic0001',
            'sent_at' => now()->subMinute(),
        ]);

        $usageLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => 'SMatomic0001',
            'recipient' => $recipient->phone_number,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
        ]);

        $event = 'eloquent.updating: ' . WhatsAppUsageLog::class;

        Event::listen($event, static function (): void {
            throw new RuntimeException('forced usage-log failure');
        });

        $thrown = null;

        try {
            resolve(DeliveryStatusIngestion::class)->applyStatus('SMatomic0001', 'delivered');
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        } finally {
            Event::forget($event);
        }

        $this->assertNotNull($thrown, 'The forced usage-log failure must surface to the caller.');

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->status);
        $this->assertNull($recipient->delivered_at);
        $this->assertSame(WhatsAppUsageLogStatusEnum::SENT, $usageLog->status);
        $this->assertNull($usageLog->delivered_at);
    }

    #[Test]
    public function concurrent_duplicate_delivered_callbacks_write_delivered_at_once(): void
    {
        // Commit RefreshDatabase's transaction so a second MySQL connection
        // can hold its own transaction and snapshot on the same rows.
        DB::commit();

        $messageId = 'SMrace' . bin2hex(random_bytes(8));
        ['gym' => $gym, 'recipient' => $recipient, 'usageLog' => $usageLog] = $this->createRaceScenario($messageId);
        $firstDeliveredAt = Carbon::createFromTimestamp(self::FIRST_EVENT_TIMESTAMP)->toDateTimeString();
        $ingestion = resolve(DeliveryStatusIngestion::class);

        config(['database.connections.delivery_status_race' => config('database.connections.mysql')]);
        DB::purge('delivery_status_race');
        $race = DB::connection('delivery_status_race');

        try {
            $race->beginTransaction();
            $race->table('whatsapp_broadcast_recipients')->where('twilio_message_sid', $messageId)->first();
            $race->table('whatsapp_usage_logs')->where('twilio_message_sid', $messageId)->first();

            DB::beginTransaction();

            $this->assertTrue($ingestion->applyStatus(
                $messageId,
                'delivered',
                Carbon::createFromTimestamp(self::FIRST_EVENT_TIMESTAMP),
            ));

            DB::commit();

            DB::setDefaultConnection('delivery_status_race');

            $this->assertFalse($ingestion->applyStatus(
                $messageId,
                'delivered',
                Carbon::createFromTimestamp(self::SECOND_EVENT_TIMESTAMP),
            ), 'The duplicate callback must not apply a second state change.');

            DB::setDefaultConnection('mysql');

            $recipient->refresh();
            $usageLog->refresh();

            $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
            $this->assertSame($firstDeliveredAt, $recipient->delivered_at?->toDateTimeString());
            $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
            $this->assertSame($firstDeliveredAt, $usageLog->delivered_at?->toDateTimeString());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if ($race->transactionLevel() > 0) {
                $race->rollBack();
            }

            DB::setDefaultConnection('mysql');
            DB::purge('delivery_status_race');

            $this->deleteRaceScenario($gym, $recipient, $usageLog);
        }
    }

    #[Test]
    public function normalized_meta_envelope_statuses_apply_forward_only_across_both_records(): void
    {
        $messageId = 'wamid.normalisedservice001';
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createRaceScenario($messageId);
        $ingestion = resolve(DeliveryStatusIngestion::class);

        $this->assertSame(1, $ingestion->ingestMetaEnvelope($this->metaEnvelope($messageId, '  READ ', self::FIRST_EVENT_TIMESTAMP)));

        $recipient->refresh();
        $usageLog->refresh();

        $deliveredAt = Carbon::createFromTimestamp(self::FIRST_EVENT_TIMESTAMP)->toDateTimeString();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());

        $this->assertSame(0, $ingestion->ingestMetaEnvelope($this->metaEnvelope($messageId, ' sent ', self::SECOND_EVENT_TIMESTAMP)));
        $this->assertSame(0, $ingestion->ingestMetaEnvelope($this->metaEnvelope($messageId, ' FAILED ', self::SECOND_EVENT_TIMESTAMP)));

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());
    }

    /**
     * @return array{gym: Gym, recipient: WhatsAppBroadcastRecipient, usageLog: WhatsAppUsageLog}
     */
    private function createRaceScenario(string $messageId): array
    {
        $gym = Gym::factory()->create();
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
        ]);

        $recipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'status' => WhatsAppBroadcastRecipientStatusEnum::SENT,
            'twilio_message_sid' => $messageId,
            'sent_at' => now()->subMinute(),
            'delivered_at' => null,
        ]);

        $usageLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => $messageId,
            'recipient' => $recipient->phone_number,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
            'delivered_at' => null,
        ]);

        return ['gym' => $gym, 'recipient' => $recipient, 'usageLog' => $usageLog];
    }

    private function deleteRaceScenario(
        Gym $gym,
        WhatsAppBroadcastRecipient $recipient,
        WhatsAppUsageLog $usageLog,
    ): void {
        WhatsAppUsageLog::query()->where('id', $usageLog->id)->delete();
        WhatsAppBroadcastRecipient::query()->where('id', $recipient->id)->delete();
        WhatsAppBroadcast::query()->where('id', $recipient->whatsapp_broadcast_id)->delete();
        WhatsAppTemplate::query()->where('id', $usageLog->whatsapp_template_id)->delete();
        GymMember::query()->where('id', $recipient->member_id)->delete();
        Gym::query()->where('id', $gym->id)->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function metaEnvelope(string $messageId, string $status, int $timestamp): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => 'service_test_waba',
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'messaging_product' => 'whatsapp',
                                'statuses' => [
                                    [
                                        'id' => $messageId,
                                        'status' => $status,
                                        'timestamp' => (string) $timestamp,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
