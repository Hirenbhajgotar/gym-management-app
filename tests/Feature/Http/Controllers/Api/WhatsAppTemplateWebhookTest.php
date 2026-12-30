<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Jobs\ProcessMetaDeliveryStatusWebhook;
use App\Jobs\ProcessMetaTemplateWebhook;
use App\Models\Gym;
use App\Models\GymMember;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppUsageLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class WhatsAppTemplateWebhookTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const VERIFY_TOKEN = 'test_verify_token';

    private const APP_SECRET = 'test_app_secret';

    private const EVENT_TIMESTAMP = 1767225600;

    protected Gym $gym;

    protected WhatsAppAccount $whatsappAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        $this->whatsappAccount = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'waba_id' => 'test_waba_123',
            'status' => 'active',
            'verification_status' => 'verified',
        ]);

        Config::set('services.meta.webhook_verify_token', self::VERIFY_TOKEN);
        Config::set('services.meta.app_secret', self::APP_SECRET);
    }

    #[Test]
    public function test_verify_webhook_valid_token_returns_challenge(): void
    {
        $response = $this->get('/api/webhooks/whatsapp/templates-status?hub_mode=subscribe&hub_verify_token=test_verify_token&hub_challenge=12345');

        $response->assertOk();
        $response->assertContent('12345');
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    #[Test]
    public function test_verify_webhook_invalid_token_returns_403(): void
    {
        $response = $this->get('/api/webhooks/whatsapp/templates-status?hub_mode=subscribe&hub_verify_token=wrong_token&hub_challenge=12345');

        $response->assertForbidden();
        $response->assertJson(['error' => 'Verification failed']);
    }

    #[Test]
    public function test_verify_webhook_missing_params_returns_403(): void
    {
        $response = $this->get('/api/webhooks/whatsapp/templates-status');

        $response->assertForbidden();
    }

    #[Test]
    public function test_webhook_invalid_signature_returns_401(): void
    {
        Log::spy();

        $response = $this->postJson('/api/webhooks/whatsapp/templates-status', [
            'entry' => [
                [
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'APPROVED',
                                'message_template_id' => '123456',
                            ],
                        ],
                    ],
                ],
            ],
        ], ['X-Hub-Signature-256' => 'sha256=invalid']);

        $response->assertUnauthorized();
        $response->assertJson(['error' => 'Invalid signature']);

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context): bool {
                return str_contains(strtolower($message), 'invalid signature') && ! isset($context['signature']);
            });
    }

    #[Test]
    public function test_webhook_without_signature_returns_401(): void
    {
        $response = $this->postJson('/api/webhooks/whatsapp/templates-status', [
            'entry' => [
                [
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'APPROVED',
                                'message_template_id' => '123456',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertUnauthorized();
        $response->assertJson(['error' => 'Missing signature']);
    }

    #[Test]
    public function test_webhook_valid_signature_dispatches_job(): void
    {
        Queue::fake();

        $payload = json_encode([
            'entry' => [
                [
                    'id' => 'test_waba_123',
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'APPROVED',
                                'message_template_id' => 'test_template_123',
                                'message_template_name' => 'test_template',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $signature = $this->computeSignature($payload, 'test_app_secret');

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($payload),
            ],
            $payload
        );

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertPushed(ProcessMetaTemplateWebhook::class, function ($job) {
            return $job->metaTemplateId === 'test_template_123'
                && $job->event === 'APPROVED';
        });
        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_webhook_handles_multiple_template_updates(): void
    {
        Queue::fake();

        $payload = json_encode([
            'entry' => [
                [
                    'id' => 'test_waba_123',
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'APPROVED',
                                'message_template_id' => 'template_1',
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'test_waba_456',
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'REJECTED',
                                'message_template_id' => 'template_2',
                                'reason' => 'Policy violation',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $signature = $this->computeSignature($payload, 'test_app_secret');

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($payload),
            ],
            $payload
        );

        $response->assertOk();

        Queue::assertPushed(ProcessMetaTemplateWebhook::class, 2);
    }

    #[Test]
    public function test_webhook_dispatches_provider_deletion_event_job(): void
    {
        Queue::fake();

        $response = $this->postSignedPayload([
            'entry' => [
                [
                    'id' => 'test_waba_123',
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'DELETED',
                                'message_template_id' => 'test_template_deleted',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertOk();

        Queue::assertPushed(ProcessMetaTemplateWebhook::class, function (ProcessMetaTemplateWebhook $job): bool {
            return $job->metaTemplateId === 'test_template_deleted'
                && $job->event === 'DELETED';
        });
    }

    #[Test]
    public function test_webhook_ignores_non_template_status_changes(): void
    {
        Queue::fake();

        $payload = json_encode([
            'entry' => [
                [
                    'changes' => [
                        [
                            'field' => 'some_other_field',
                            'value' => [
                                'event' => 'APPROVED',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $signature = $this->computeSignature($payload, 'test_app_secret');

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($payload),
            ],
            $payload
        );

        $response->assertOk();

        Queue::assertNotPushed(ProcessMetaTemplateWebhook::class);
        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_delivery_status_payload_updates_recipient_and_usage_log(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.template-endpoint');

        $deliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP);

        $response = $this->postSignedPayload($this->metaStatusPayload('wamid.template-endpoint', 'delivered', self::EVENT_TIMESTAMP));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $usageLog->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function test_failed_delivery_status_payload_updates_failure_reason(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('wamid.template-endpoint-failed');

        $response = $this->postSignedPayload($this->metaStatusPayload('wamid.template-endpoint-failed', 'failed', self::EVENT_TIMESTAMP, [
            [
                'code' => 131026,
                'title' => 'Message undeliverable',
            ],
        ]));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $recipient->status);
        $this->assertStringContainsString('131026', (string) $recipient->failure_reason);

        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $usageLog->status);
        $this->assertSame($recipient->failure_reason, $usageLog->error_message);
    }

    #[Test]
    public function test_mixed_payload_handles_template_status_and_delivery_status(): void
    {
        Queue::fake();

        $payload = json_encode([
            'entry' => [
                [
                    'id' => 'test_waba_123',
                    'changes' => [
                        [
                            'field' => 'message_template_status_update',
                            'value' => [
                                'event' => 'APPROVED',
                                'message_template_id' => 'template_mixed',
                            ],
                        ],
                        [
                            'field' => 'messages',
                            'value' => [
                                'messaging_product' => 'whatsapp',
                                'statuses' => [
                                    [
                                        'id' => 'wamid.mixed',
                                        'status' => 'delivered',
                                        'timestamp' => (string) self::EVENT_TIMESTAMP,
                                        'recipient_id' => '+919876543210',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $signature = $this->computeSignature($payload, self::APP_SECRET);

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($payload),
            ],
            $payload
        );

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertPushed(ProcessMetaTemplateWebhook::class, function ($job) {
            return $job->metaTemplateId === 'template_mixed'
                && $job->event === 'APPROVED';
        });
        Queue::assertPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_inbound_messages_field_without_statuses_does_not_dispatch_delivery_job(): void
    {
        Queue::fake();

        $response = $this->postSignedPayload([
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => 'test_waba_123',
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'messaging_product' => 'whatsapp',
                                'messages' => [
                                    [
                                        'from' => '919876543210',
                                        'id' => 'wamid.inbound',
                                        'type' => 'text',
                                        'text' => ['body' => 'Hello'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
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
        $signature = $this->computeSignature($json, self::APP_SECRET);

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
            $json
        );
    }

    private function computeSignature(string $payload, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $payload, $secret);
    }
}
