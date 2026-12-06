<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Jobs\ProcessMetaDeliveryStatusWebhook;
use App\Jobs\PublishWhatsAppStats;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use App\Services\WhatsApp\DeliveryStatusIngestion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppLeadWebhookTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const VERIFY_TOKEN = 'test_verify_token';

    private const APP_SECRET = 'test_app_secret';

    private const EVENT_TIMESTAMP = 1767225600;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        Config::set('services.meta.webhook_verify_token', self::VERIFY_TOKEN);
        Config::set('services.meta.app_secret', self::APP_SECRET);
    }

    #[Test]
    public function test_verify_webhook_valid_token_returns_challenge(): void
    {
        $response = $this->get('/api/webhooks/whatsapp/messages?hub_mode=subscribe&hub_verify_token=' . self::VERIFY_TOKEN . '&hub_challenge=98765');

        $response->assertOk();
        $response->assertContent('98765');
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    #[Test]
    public function test_verify_webhook_wrong_token_is_rejected(): void
    {
        $response = $this->get('/api/webhooks/whatsapp/messages?hub_mode=subscribe&hub_verify_token=wrong_token&hub_challenge=98765');

        $response->assertForbidden();
        $response->assertJson(['error' => 'Verification failed']);
    }

    #[Test]
    public function test_webhook_without_signature_is_rejected_and_logged(): void
    {
        Log::spy();

        $response = $this->postJson('/api/webhooks/whatsapp/messages', $this->statusPayload('wamid.unknown', 'delivered', self::EVENT_TIMESTAMP));

        $response->assertUnauthorized();
        $response->assertJson(['error' => 'Missing signature']);

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context): bool {
                return str_contains(strtolower($message), 'missing signature');
            });
    }

    #[Test]
    public function test_webhook_with_invalid_signature_is_rejected_and_logged(): void
    {
        Log::spy();

        $response = $this->postJson(
            '/api/webhooks/whatsapp/messages',
            $this->statusPayload('wamid.unknown', 'delivered', self::EVENT_TIMESTAMP),
            ['X-Hub-Signature-256' => 'sha256=invalid']
        );

        $response->assertUnauthorized();
        $response->assertJson(['error' => 'Invalid signature']);

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context): bool {
                return str_contains(strtolower($message), 'signature') && ! isset($context['signature']);
            });
    }

    #[Test]
    public function test_webhook_with_valid_signature_is_queued(): void
    {
        Queue::fake();

        $payload = $this->statusPayload('wamid.queued', 'delivered', self::EVENT_TIMESTAMP);

        $response = $this->postSignedPayload($payload);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_verify_webhook_rejection_does_not_log_the_verify_token(): void
    {
        Log::spy();

        $response = $this->get('/api/webhooks/whatsapp/messages?hub_mode=subscribe&hub_verify_token=wrong_token&hub_challenge=98765');

        $response->assertForbidden();

        $receivedTokenPrefix = substr('wrong_token', 0, 8);
        $expectedTokenPrefix = substr(self::VERIFY_TOKEN, 0, 8);

        foreach (['info', 'warning'] as $level) {
            Log::shouldNotHaveReceived($level, function (string $message, array $context = []) use ($receivedTokenPrefix, $expectedTokenPrefix): bool {
                $encodedContext = (string) json_encode($context);

                return array_key_exists('hub_verify_token', $context)
                    || array_key_exists('expected_token', $context)
                    || str_contains($encodedContext, $receivedTokenPrefix)
                    || str_contains($encodedContext, $expectedTokenPrefix);
            });
        }
    }

    #[Test]
    public function test_signed_inbound_only_payload_is_acknowledged_without_dispatching_delivery_statuses(): void
    {
        Queue::fake();

        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'test_waba_123',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'messages' => [[
                            'from' => '+919876543210',
                            'id' => 'wamid.inbound-only',
                            'type' => 'text',
                        ]],
                    ],
                ]],
            ]],
        ];

        $response = $this->postSignedPayload($payload);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_signed_payload_with_empty_statuses_is_acknowledged_without_dispatch(): void
    {
        Queue::fake();

        $payload = $this->statusPayload('wamid.empty-statuses', 'delivered', self::EVENT_TIMESTAMP);
        $payload['entry'][0]['changes'][0]['value']['statuses'] = [];

        $response = $this->postSignedPayload($payload);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_signed_malformed_payload_is_acknowledged_without_dispatch(): void
    {
        Queue::fake();

        $response = $this->postSignedPayload(['object' => 'whatsapp_business_account']);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_delivered_callback_requests_a_realtime_stats_publish_for_the_gym(): void
    {
        $this->createDeliveryScenario('wamid.stats-publish');

        Queue::fake();

        $job = new ProcessMetaDeliveryStatusWebhook(
            $this->statusPayload('wamid.stats-publish', 'delivered', self::EVENT_TIMESTAMP)
        );

        $job->handle(resolve(DeliveryStatusIngestion::class));

        Queue::assertPushed(
            PublishWhatsAppStats::class,
            fn (PublishWhatsAppStats $publish): bool => $publish->gymId === $this->gym->id
        );
    }

    #[Test]
    public function test_delivered_callback_updates_recipient_and_usage_log(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.delivered');

        $deliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP);

        $response = $this->postSignedPayload($this->statusPayload('wamid.delivered', 'delivered', self::EVENT_TIMESTAMP));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $usageLog->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function test_read_callback_marks_recipient_read_and_usage_log_delivered(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.read');

        $readAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP);

        $response = $this->postSignedPayload($this->statusPayload('wamid.read', 'read', self::EVENT_TIMESTAMP));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $recipient->status);
        $this->assertSame($readAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($readAt->toDateTimeString(), $usageLog->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function test_failed_callback_updates_recipient_and_usage_log_with_reason(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.failed');

        $response = $this->postSignedPayload($this->statusPayload('wamid.failed', 'failed', self::EVENT_TIMESTAMP, [
            [
                'code' => 131026,
                'title' => 'Message undeliverable',
            ],
        ]));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $recipient->status);
        $this->assertNotNull($recipient->failure_reason);
        $this->assertStringContainsString('131026', (string) $recipient->failure_reason);
        $this->assertStringContainsString('Message undeliverable', (string) $recipient->failure_reason);

        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $usageLog->status);
        $this->assertSame($recipient->failure_reason, $usageLog->error_message);
    }

    #[Test]
    public function test_undelivered_callback_is_treated_as_failure(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.undelivered');

        $response = $this->postSignedPayload($this->statusPayload('wamid.undelivered', 'undelivered', self::EVENT_TIMESTAMP));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $recipient->status);
        $this->assertNotNull($recipient->failure_reason);

        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $usageLog->status);
        $this->assertNotNull($usageLog->error_message);
    }

    #[Test]
    public function test_out_of_order_sent_callback_does_not_downgrade_delivered_state(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario(
            'wamid.out-of-order',
            WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            WhatsAppUsageLogStatusEnum::DELIVERED,
        );

        $originalDeliveredAt = $recipient->delivered_at?->toDateTimeString();
        $this->assertNotNull($originalDeliveredAt);

        $response = $this->postSignedPayload($this->statusPayload('wamid.out-of-order', 'sent', self::EVENT_TIMESTAMP + 30));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($originalDeliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
    }

    #[Test]
    public function test_duplicate_delivered_callback_does_not_change_delivered_timestamp(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.duplicate');

        $firstDeliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP);

        $this->postSignedPayload($this->statusPayload('wamid.duplicate', 'delivered', self::EVENT_TIMESTAMP))
            ->assertOk();

        $this->postSignedPayload($this->statusPayload('wamid.duplicate', 'delivered', self::EVENT_TIMESTAMP + 600))
            ->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($firstDeliveredAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());
        $this->assertSame($firstDeliveredAt->toDateTimeString(), $usageLog->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function test_failed_callback_does_not_override_an_already_delivered_recipient(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario(
            'wamid.delivered-then-failed',
            WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            WhatsAppUsageLogStatusEnum::DELIVERED,
        );

        $response = $this->postSignedPayload($this->statusPayload('wamid.delivered-then-failed', 'failed', self::EVENT_TIMESTAMP));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertNull($recipient->failure_reason);

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertNull($usageLog->error_message);
    }

    #[Test]
    public function test_unknown_message_id_is_acknowledged_and_logged_with_masked_id(): void
    {
        Log::spy();

        $unknownId = 'wamid.unknown-0123456789abcdef';

        $response = $this->postSignedPayload($this->statusPayload($unknownId, 'delivered', self::EVENT_TIMESTAMP));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context) use ($unknownId): bool {
                $loggedId = $context['message_id'] ?? '';
                $encodedContext = (string) json_encode($context);

                return str_contains(strtolower($message), 'unknown')
                    && is_string($loggedId)
                    && $loggedId !== $unknownId
                    && str_contains($loggedId, '*')
                    && ! str_contains($encodedContext, $unknownId);
            });
    }

    /**
     * @return array{recipient: WhatsAppBroadcastRecipient, usageLog: WhatsAppUsageLog}
     */
    private function createDeliveryScenario(
        string $messageId,
        WhatsAppBroadcastRecipientStatusEnum $recipientStatus = WhatsAppBroadcastRecipientStatusEnum::SENT,
        WhatsAppUsageLogStatusEnum $usageStatus = WhatsAppUsageLogStatusEnum::SENT,
    ): array {
        $member = GymMember::factory()->create(['gym_id' => $this->gym->id]);
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $this->gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $template->id,
        ]);

        $recipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'status' => $recipientStatus,
            'twilio_message_sid' => $messageId,
            'sent_at' => now()->subMinute(),
            'delivered_at' => $recipientStatus === WhatsAppBroadcastRecipientStatusEnum::DELIVERED
                ? now()->subSeconds(30)
                : null,
        ]);

        $usageLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $this->gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => $messageId,
            'recipient' => $recipient->phone_number,
            'credits_used' => 1,
            'twilio_cost' => 0,
            'status' => $usageStatus,
            'sent_at' => now()->subMinute(),
            'delivered_at' => $usageStatus === WhatsAppUsageLogStatusEnum::DELIVERED
                ? now()->subSeconds(30)
                : null,
        ]);

        return ['recipient' => $recipient, 'usageLog' => $usageLog];
    }

    /**
     * @param  array<int, array<string, mixed>>  $errors
     * @return array<string, mixed>
     */
    private function statusPayload(string $messageId, string $status, int $timestamp, array $errors = []): array
    {
        $statusEntry = [
            'id' => $messageId,
            'status' => $status,
            'timestamp' => (string) $timestamp,
            'recipient_id' => '+919876543210',
        ];

        if ($errors !== []) {
            $statusEntry['errors'] = $errors;
        }

        return [
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => 'test_waba_123',
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'messaging_product' => 'whatsapp',
                                'metadata' => [
                                    'display_phone_number' => '919876543210',
                                    'phone_number_id' => 'test_phone_number_id',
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
    private function postSignedPayload(array $payload): \Illuminate\Testing\TestResponse
    {
        $json = (string) json_encode($payload);
        $signature = 'sha256=' . hash_hmac('sha256', $json, self::APP_SECRET);

        return $this->call(
            'POST',
            '/api/webhooks/whatsapp/messages',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($json),
            ],
            $json
        );
    }
}
