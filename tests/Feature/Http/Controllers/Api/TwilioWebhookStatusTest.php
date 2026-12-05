<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Jobs\ProcessTwilioDeliveryStatusWebhook;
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
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

class TwilioWebhookStatusTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private const STATUS_URL = 'http://localhost/api/webhooks/twilio/status';

    private const MASTER_TOKEN = 'master_auth_token';

    private const TENANT_TOKEN = 'tenant_subaccount_auth_token';

    private const EVENT_TIMESTAMP = 1767225600;

    private Gym $gym;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'twilio_account_sid' => 'ACtenant_sid',
            'twilio_auth_token' => self::TENANT_TOKEN,
            'status' => 'active',
            'verification_status' => 'verified',
        ]);

        Config::set('services.twilio.master_token', self::MASTER_TOKEN);
    }

    #[Test]
    public function test_callback_signed_with_tenant_token_updates_recipient_and_usage_log(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('SMdelivered0001');

        $deliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP);

        $response = $this->postSignedCallback($this->statusPayload('SMdelivered0001', 'delivered', self::EVENT_TIMESTAMP));

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());

        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
        $this->assertSame($deliveredAt->toDateTimeString(), $usageLog->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function test_callback_signed_with_master_token_is_accepted(): void
    {
        ['recipient' => $recipient] = $this->createDeliveryScenario('SMdelivered0002');

        $response = $this->postSignedCallback(
            $this->statusPayload('SMdelivered0002', 'read', self::EVENT_TIMESTAMP),
            self::MASTER_TOKEN,
        );

        $response->assertOk();

        $recipient->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::READ, $recipient->status);
    }

    #[Test]
    public function test_failed_callback_writes_failure_reason_and_usage_log_error(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('SMfailed0001');

        $response = $this->postSignedCallback($this->statusPayload('SMfailed0001', 'failed', self::EVENT_TIMESTAMP, [
            'ErrorCode' => '30008',
            'ErrorMessage' => 'Unknown error while sending the message',
        ]));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::FAILED, $recipient->status);
        $this->assertStringContainsString('30008', (string) $recipient->failure_reason);
        $this->assertStringContainsString('Unknown error', (string) $recipient->failure_reason);

        $this->assertSame(WhatsAppUsageLogStatusEnum::FAILED, $usageLog->status);
        $this->assertSame($recipient->failure_reason, $usageLog->error_message);
    }

    #[Test]
    public function test_invalid_signature_is_rejected_and_logged(): void
    {
        Log::spy();

        ['recipient' => $recipient] = $this->createDeliveryScenario('SMinvalid0001');

        $response = $this->post('/api/webhooks/twilio/status', $this->statusPayload('SMinvalid0001', 'delivered', self::EVENT_TIMESTAMP), [
            'X-Twilio-Signature' => 'invalid-signature',
        ]);

        $response->assertForbidden();
        $response->assertJson(['error' => 'Invalid signature']);

        $recipient->refresh();
        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->status);
        $this->assertNull($recipient->delivered_at);

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message): bool {
                return str_contains(strtolower($message), 'invalid') && str_contains(strtolower($message), 'signature');
            });
    }

    #[Test]
    public function test_out_of_order_sent_callback_does_not_downgrade_a_delivered_message(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario(
            'SMoutoforder01',
            WhatsAppBroadcastRecipientStatusEnum::DELIVERED,
            WhatsAppUsageLogStatusEnum::DELIVERED,
        );

        $originalDeliveredAt = $recipient->delivered_at?->toDateTimeString();
        $this->assertNotNull($originalDeliveredAt);

        $response = $this->postSignedCallback($this->statusPayload('SMoutoforder01', 'sent', self::EVENT_TIMESTAMP + 30));

        $response->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($originalDeliveredAt, $recipient->delivered_at?->toDateTimeString());
        $this->assertSame(WhatsAppUsageLogStatusEnum::DELIVERED, $usageLog->status);
    }

    #[Test]
    public function test_duplicate_delivered_callback_does_not_change_the_delivered_timestamp(): void
    {
        ['recipient' => $recipient, 'usageLog' => $usageLog] = $this->createDeliveryScenario('SMduplicate01');

        $firstDeliveredAt = Carbon::createFromTimestamp(self::EVENT_TIMESTAMP);

        $this->postSignedCallback($this->statusPayload('SMduplicate01', 'delivered', self::EVENT_TIMESTAMP))
            ->assertOk();

        $this->postSignedCallback($this->statusPayload('SMduplicate01', 'delivered', self::EVENT_TIMESTAMP + 600))
            ->assertOk();

        $recipient->refresh();
        $usageLog->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::DELIVERED, $recipient->status);
        $this->assertSame($firstDeliveredAt->toDateTimeString(), $recipient->delivered_at?->toDateTimeString());
        $this->assertSame($firstDeliveredAt->toDateTimeString(), $usageLog->delivered_at?->toDateTimeString());
    }

    #[Test]
    public function test_missing_message_fields_are_rejected(): void
    {
        $response = $this->post('/api/webhooks/twilio/status', [
            'MessageSid' => 'SMmissing0001',
        ], [
            'X-Twilio-Signature' => 'anything',
        ]);

        $response->assertUnprocessable();
        $response->assertJson(['error' => 'Missing required fields']);
    }

    #[Test]
    public function test_valid_callback_dispatches_the_delivery_status_job(): void
    {
        $this->createDeliveryScenario('SMqueued0001');

        Queue::fake();

        $response = $this->postSignedCallback($this->statusPayload('SMqueued0001', 'delivered', self::EVENT_TIMESTAMP));

        $response->assertOk();

        Queue::assertPushed(ProcessTwilioDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_unknown_message_id_is_acknowledged_and_logged_masked(): void
    {
        Log::spy();

        $unknownId = 'SMunknown0001abcdef';

        $response = $this->postSignedCallback(
            $this->statusPayload($unknownId, 'delivered', self::EVENT_TIMESTAMP),
            self::MASTER_TOKEN,
        );

        $response->assertOk();
        $response->assertJson(['success' => true]);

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

    #[Test]
    public function test_callback_signed_with_another_gyms_token_for_a_known_message_is_rejected(): void
    {
        $otherGym = Gym::factory()->create();

        WhatsAppAccount::query()->create([
            'gym_id' => $otherGym->id,
            'twilio_account_sid' => 'ACother_sid',
            'twilio_auth_token' => 'other_gym_auth_token',
            'status' => 'active',
            'verification_status' => 'verified',
        ]);

        ['recipient' => $recipient] = $this->createDeliveryScenario('SMothergym0001', gym: $otherGym);

        $response = $this->postSignedCallback(
            $this->statusPayload('SMothergym0001', 'delivered', self::EVENT_TIMESTAMP, [
                'AccountSid' => 'ACtenant_sid',
            ]),
            self::TENANT_TOKEN,
        );

        $response->assertForbidden();
        $response->assertJson(['error' => 'Invalid signature']);

        $recipient->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->status);
        $this->assertNull($recipient->delivered_at);
    }

    #[Test]
    public function test_sms_only_callback_fields_are_rejected(): void
    {
        $response = $this->post('/api/webhooks/twilio/status', [
            'SmsSid' => 'SMsmssid0001',
            'SmsStatus' => 'delivered',
        ], [
            'X-Twilio-Signature' => 'anything',
        ]);

        $response->assertUnprocessable();
        $response->assertJson(['error' => 'Missing required fields']);
    }

    #[Test]
    public function test_canceled_status_is_ignored_without_changing_the_recipient(): void
    {
        ['recipient' => $recipient] = $this->createDeliveryScenario('SMcanceled0001');

        $response = $this->postSignedCallback($this->statusPayload('SMcanceled0001', 'canceled', self::EVENT_TIMESTAMP));

        $response->assertOk();

        $recipient->refresh();

        $this->assertSame(WhatsAppBroadcastRecipientStatusEnum::SENT, $recipient->status);
        $this->assertNull($recipient->failure_reason);
    }

    /**
     * @return array{recipient: WhatsAppBroadcastRecipient, usageLog: WhatsAppUsageLog}
     */
    private function createDeliveryScenario(
        string $messageSid,
        WhatsAppBroadcastRecipientStatusEnum $recipientStatus = WhatsAppBroadcastRecipientStatusEnum::SENT,
        WhatsAppUsageLogStatusEnum $usageStatus = WhatsAppUsageLogStatusEnum::SENT,
        ?Gym $gym = null,
    ): array {
        $gym ??= $this->gym;

        $member = GymMember::factory()->create(['gym_id' => $gym->id]);
        $template = WhatsAppTemplate::factory()->create(['gym_id' => $gym->id]);
        $broadcast = WhatsAppBroadcast::factory()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
        ]);

        $recipient = WhatsAppBroadcastRecipient::factory()->create([
            'whatsapp_broadcast_id' => $broadcast->id,
            'member_id' => $member->id,
            'status' => $recipientStatus,
            'twilio_message_sid' => $messageSid,
            'sent_at' => now()->subMinute(),
            'delivered_at' => $recipientStatus === WhatsAppBroadcastRecipientStatusEnum::DELIVERED
                ? now()->subSeconds(30)
                : null,
        ]);

        $usageLog = WhatsAppUsageLog::query()->create([
            'gym_id' => $gym->id,
            'whatsapp_template_id' => $template->id,
            'twilio_message_sid' => $messageSid,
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function statusPayload(string $messageSid, string $status, int $timestamp, array $overrides = []): array
    {
        return array_merge([
            'MessageSid' => $messageSid,
            'MessageStatus' => $status,
            'AccountSid' => 'ACtenant_sid',
            'From' => 'whatsapp:+14155551234',
            'To' => 'whatsapp:+919876543210',
            'Timestamp' => (string) $timestamp,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSignedCallback(array $payload, string $authToken = self::TENANT_TOKEN): TestResponse
    {
        $signature = (new RequestValidator($authToken))->computeSignature(self::STATUS_URL, $payload);

        return $this->post('/api/webhooks/twilio/status', $payload, [
            'X-Twilio-Signature' => $signature,
        ]);
    }
}
