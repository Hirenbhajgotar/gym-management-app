<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use ArrayObject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Delivery callbacks are observed where they land: the signed webhook response,
 * the persisted recipient and usage log, and the structured audit log entry.
 */
class WhatsAppDeliveryAuditTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const APP_SECRET = 'audit_test_app_secret';

    private const WABA_ID = 'audit_test_waba';

    private const EVENT_TIMESTAMP = 1767225600;

    private const RECIPIENT_PHONE = '+919876543210';

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'waba_id' => self::WABA_ID,
            'twilio_account_sid' => 'ACaudittenant',
            'twilio_auth_token' => 'audit_tenant_token',
            'status' => 'active',
            'verification_status' => 'verified',
        ]);

        Config::set('services.meta.app_secret', self::APP_SECRET);
        Config::set('services.meta.webhook_verify_token', 'audit_verify_token');
        Config::set('services.twilio.master_token', 'audit_master_token');
    }

    #[Test]
    public function test_unknown_meta_message_id_is_acknowledged_with_a_masked_audit_entry(): void
    {
        $records = $this->captureLogs();
        $unknownId = 'wamid.unknown0000000001';

        $response = $this->postSignedMetaPayload(
            $this->metaStatusPayload($unknownId, 'delivered', self::EVENT_TIMESTAMP),
        );

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit, 'A structured delivery audit entry was not logged.');
        $this->assertSame($this->gym->id, $audit['gym_id'] ?? null);
        $this->assertSame('delivered', $audit['status'] ?? null);
        $this->assertSame('unmatched', $audit['outcome'] ?? null);
        $this->assertNotSame($unknownId, $audit['message_id'] ?? null);
        $this->assertStringContainsString('*', (string) ($audit['message_id'] ?? ''));
        $this->assertLogContainsNoSecretsOrRawPayload($records, $unknownId);
    }

    #[Test]
    public function test_applied_meta_callback_logs_applied_outcome_and_updates_both_records(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.applied0000000001');
        $records = $this->captureLogs();

        $response = $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.applied0000000001', 'delivered', self::EVENT_TIMESTAMP),
        );

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $recipient->refresh();
        $usageLog->refresh();

        $deliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP)->toDateTimeString();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame($this->gym->id, $audit['gym_id'] ?? null);
        $this->assertSame('delivered', $audit['status'] ?? null);
        $this->assertSame('applied', $audit['outcome'] ?? null);
        $this->assertNotSame('wamid.applied0000000001', $audit['message_id'] ?? null);
    }

    #[Test]
    public function test_duplicate_meta_callback_logs_unchanged_outcome_and_preserves_the_first_timestamp(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.duplicate000001');
        $firstDeliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP)->toDateTimeString();

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.duplicate000001', 'delivered', self::EVENT_TIMESTAMP),
        )->assertOk();

        $records = $this->captureLogs();

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.duplicate000001', 'delivered', self::EVENT_TIMESTAMP + 600),
        )->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($firstDeliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame($firstDeliveredAt, $usageLog->delivered_at?->toDateTimeString());

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame('unchanged', $audit['outcome'] ?? null);
        $this->assertSame('delivered', $audit['status'] ?? null);
    }

    #[Test]
    public function test_out_of_order_meta_callback_logs_unchanged_outcome_and_does_not_downgrade_state(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.outoforder00001');

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.outoforder00001', 'delivered', self::EVENT_TIMESTAMP),
        )->assertOk();

        $deliveredAt = $recipient->fresh()->delivered_at?->toDateTimeString();
        $this->assertNotNull($deliveredAt);

        $records = $this->captureLogs();

        $response = $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.outoforder00001', 'sent', self::EVENT_TIMESTAMP + 30),
        );

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame('sent', $audit['status'] ?? null);
        $this->assertSame('unchanged', $audit['outcome'] ?? null);
    }

    #[Test]
    public function test_unknown_twilio_message_id_uses_the_same_masked_audit_entry(): void
    {
        $records = $this->captureLogs();
        $unknownSid = 'SMunknownaudit00000001';

        $response = $this->postSignedTwilioPayload([
            'MessageSid' => $unknownSid,
            'MessageStatus' => 'delivered',
            'AccountSid' => 'ACaudittenant',
            'From' => 'whatsapp:+14155551234',
            'To' => 'whatsapp:' . self::RECIPIENT_PHONE,
            'Timestamp' => (string) self::EVENT_TIMESTAMP,
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame('delivered', $audit['status'] ?? null);
        $this->assertSame('unmatched', $audit['outcome'] ?? null);
        $this->assertNotSame($unknownSid, $audit['message_id'] ?? null);
        $this->assertStringContainsString('*', (string) ($audit['message_id'] ?? ''));
        $this->assertLogContainsNoSecretsOrRawPayload($records, $unknownSid);
    }

    #[Test]
    public function test_meta_callback_with_mixed_case_and_surrounding_whitespace_is_applied(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.normalised000001');
        $records = $this->captureLogs();

        $response = $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.normalised000001', '  DeLiVeReD  ', self::EVENT_TIMESTAMP),
        );

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $recipient->refresh();
        $usageLog->refresh();

        $deliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP)->toDateTimeString();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame($this->gym->id, $audit['gym_id'] ?? null);
        $this->assertSame('delivered', $audit['status'] ?? null);
        $this->assertSame('applied', $audit['outcome'] ?? null);
        $this->assertStringContainsString('*', (string) ($audit['message_id'] ?? ''));
        $this->assertLogContainsNoSecretsOrRawPayload($records, 'wamid.normalised000001');
    }

    #[Test]
    public function test_twilio_callback_with_mixed_case_status_is_applied(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('SMnormalised000000001');
        $records = $this->captureLogs();

        $response = $this->postSignedTwilioPayload([
            'MessageSid' => 'SMnormalised000000001',
            'MessageStatus' => 'DeLiVeReD',
            'AccountSid' => 'ACaudittenant',
            'From' => 'whatsapp:+14155551234',
            'To' => 'whatsapp:' . self::RECIPIENT_PHONE,
            'Timestamp' => (string) self::EVENT_TIMESTAMP,
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $recipient->refresh();
        $usageLog->refresh();

        $deliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP)->toDateTimeString();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame($this->gym->id, $audit['gym_id'] ?? null);
        $this->assertSame('delivered', $audit['status'] ?? null);
        $this->assertSame('applied', $audit['outcome'] ?? null);
        $this->assertLogContainsNoSecretsOrRawPayload($records, 'SMnormalised000000001');
    }

    #[Test]
    public function test_terminal_failure_blocks_a_later_delivered_callback_on_both_records(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.terminal0000001');

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.terminal0000001', 'failed', self::EVENT_TIMESTAMP, [
                ['code' => 131026, 'title' => 'Message undeliverable'],
            ]),
        )->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $recipient->status);
        $this->assertSame('131026: Message undeliverable', $recipient->failure_reason);
        $this->assertNull($recipient->delivered_at);
        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $usageLog->status);
        $this->assertSame('131026: Message undeliverable', $usageLog->error_message);
        $this->assertNull($usageLog->delivered_at);

        $records = $this->captureLogs();

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.terminal0000001', '  DELIVERED ', self::EVENT_TIMESTAMP + 600),
        )->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $recipient->status);
        $this->assertNull($recipient->delivered_at);
        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $usageLog->status);
        $this->assertNull($usageLog->delivered_at);

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame('delivered', $audit['status'] ?? null);
        $this->assertSame('unchanged', $audit['outcome'] ?? null);
    }

    #[Test]
    public function test_late_sent_callback_does_not_downgrade_a_read_receipt(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.readorder000001');

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.readorder000001', '  READ ', self::EVENT_TIMESTAMP),
        )->assertOk();

        $deliveredAt = $recipient->fresh()->delivered_at?->toDateTimeString();
        $this->assertNotNull($deliveredAt);
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $recipient->fresh()->status);

        $records = $this->captureLogs();

        $this->postSignedMetaPayload(
            $this->metaStatusPayload('wamid.readorder000001', 'sent', self::EVENT_TIMESTAMP + 600),
        )->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $recipient->status);
        $this->assertSame($deliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt, $usageLog->delivered_at?->toDateTimeString());

        $audit = $this->auditContext($records);

        $this->assertNotNull($audit);
        $this->assertSame('sent', $audit['status'] ?? null);
        $this->assertSame('unchanged', $audit['outcome'] ?? null);
    }

    /**
     * @return array{recipient: WhatsAppBroadcastRecipient, usageLog: WhatsAppUsageLog}
     */
    private function createDeliveryScenario(string $messageId): array
    {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $this->gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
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
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => $messageId,
            'recipient' => $recipient->phone_number,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => WhatsAppUsageLogStatusEnum::SENT,
            'sent_at' => now()->subMinute(),
            'delivered_at' => null,
        ]);

        return ['recipient' => $recipient, 'usageLog' => $usageLog];
    }

    /**
     * @param  array<int, array<string, mixed>>  $errors
     * @return array<string, mixed>
     */
    private function metaStatusPayload(string $messageId, string $status, int $timestamp, array $errors = []): array
    {
        $statusEntry = [
            'id' => $messageId,
            'status' => $status,
            'timestamp' => (string) $timestamp,
            'recipient_id' => self::RECIPIENT_PHONE,
        ];

        if ($errors !== []) {
            $statusEntry['errors'] = $errors;
        }

        return [
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => self::WABA_ID,
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'messaging_product' => 'whatsapp',
                                'metadata' => [
                                    'display_phone_number' => '919876543210',
                                    'phone_number_id' => 'audit_phone_number_id',
                                ],
                                'statuses' => [$statusEntry],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSignedMetaPayload(array $payload): \Illuminate\Testing\TestResponse
    {
        $json = (string) json_encode($payload);
        $signature = 'sha256=' . hash_hmac('sha256', $json, self::APP_SECRET);

        return $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($json),
            ],
            $json,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSignedTwilioPayload(array $payload): \Illuminate\Testing\TestResponse
    {
        $signature = (new \Twilio\Security\RequestValidator('audit_master_token'))
            ->computeSignature('http://localhost/api/webhooks/twilio/status', $payload);

        return $this->post('/api/webhooks/twilio/status', $payload, [
            'X-Twilio-Signature' => $signature,
        ]);
    }

    /**
     * @return ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>
     */
    private function captureLogs(): ArrayObject
    {
        $records = new ArrayObject();

        foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
            Log::shouldReceive($level)->andReturnUsing(
                function (...$args) use ($records, $level): void {
                    $records->append([
                        'level' => $level,
                        'message' => (string) ($args[0] ?? ''),
                        'context' => is_array($args[1] ?? null) ? $args[1] : [],
                    ]);
                },
            );
        }

        return $records;
    }

    /**
     * @param  ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>  $records
     * @return array<string, mixed>|null
     */
    private function auditContext(ArrayObject $records): ?array
    {
        foreach ($records as $record) {
            if ($record['message'] === 'WhatsApp delivery status audit') {
                return $record['context'];
            }
        }

        return null;
    }

    /**
     * @param  ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>  $records
     */
    private function assertLogContainsNoSecretsOrRawPayload(ArrayObject $records, string $rawMessageId): void
    {
        $forbidden = [
            $rawMessageId,
            self::APP_SECRET,
            self::RECIPIENT_PHONE,
            '919876543210',
            'sha256=',
            'audit_master_token',
            'audit_tenant_token',
        ];

        $encoded = json_encode($records->getArrayCopy());

        $this->assertIsString($encoded);

        foreach ($forbidden as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }
}
