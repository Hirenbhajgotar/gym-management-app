<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Enums\WhatsAppMessagingLimitTierEnum;
use App\Enums\WhatsAppPhoneNumberQualityRatingEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Jobs\ProcessMetaAccountStateWebhook;
use App\Jobs\ProcessMetaDeliveryStatusWebhook;
use App\Jobs\ProcessMetaTemplateWebhook;
use App\Jobs\SyncWabaStatus;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Providers\MetaWhatsAppProvider;
use App\Providers\WhatsAppProviderFactory;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaWabaService;
use App\Services\WhatsApp\BroadcastLimitSyncService;
use ArrayObject;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Meta account and phone-number state callbacks are observed at the same HTTP
 * seam as template and delivery callbacks: the signed response, the persisted
 * facts and the structured, masked logs.
 */
final class WhatsAppAccountStateWebhookTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use ReusesMigratedTestDatabase;

    private const APP_SECRET = 'state_test_app_secret';

    private const WABA_ID = 'state_test_waba';

    private const PHONE_NUMBER = '919876543210';

    private const PHONE_ID = 'state_phone_id';

    private const EVENT_TIME = 1767225600;

    private Gym $gym;

    private WhatsAppAccount $account;

    private WhatsAppPhoneNumber $phone;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();

        $this->account = WhatsAppAccount::query()->create([
            'gym_id' => $this->gym->id,
            'waba_id' => self::WABA_ID,
            'status' => WhatsAppAccountStatusEnum::PENDING,
            'verification_status' => WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED,
            'broadcast_daily_limit' => 7,
            'broadcast_cooldown_minutes' => 30,
            'broadcast_limit_source' => 'manual',
        ]);

        $this->phone = WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $this->account->id,
            'phone_number' => '+' . self::PHONE_NUMBER,
            'phone_number_sid' => 'PN' . self::PHONE_ID,
            'country_code' => 'IN',
            'waba_phone_number_id' => self::PHONE_ID,
            'friendly_name' => 'Old Display Name',
            'status' => 'active',
            'type' => 'local',
        ]);

        Config::set('services.meta.app_secret', self::APP_SECRET);
    }

    #[Test]
    public function test_account_review_verdict_updates_only_the_account_status(): void
    {
        $response = $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'APPROVED'],
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->account->refresh();

        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $this->account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED, $this->account->verification_status);
        $this->assertNull($this->account->provider_messaging_limit_tier);
        $this->assertSame(7, $this->account->broadcast_daily_limit);
        $this->assertSame('manual', $this->account->broadcast_limit_source);
        $this->assertSame(30, $this->account->broadcast_cooldown_minutes);
    }

    #[Test]
    public function test_actionable_state_changes_are_queued_with_a_fast_success_response(): void
    {
        Queue::fake();

        $response = $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'APPROVED'],
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertPushed(ProcessMetaAccountStateWebhook::class);
        Queue::assertNotPushed(ProcessMetaTemplateWebhook::class);
        Queue::assertNotPushed(ProcessMetaDeliveryStatusWebhook::class);
    }

    #[Test]
    public function test_account_update_records_waba_verification_without_touching_the_review_verdict(): void
    {
        $response = $this->postSignedPayload($this->envelope(
            'account_update',
            [
                'event' => 'PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE',
                'partner_client_certification_info' => [
                    'status' => 'APPROVED',
                    'rejection_reasons' => ['NONE'],
                ],
            ],
        ));

        $response->assertOk();

        $this->account->refresh();

        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $this->account->verification_status);
        $this->assertSame(WhatsAppAccountStatusEnum::PENDING, $this->account->status);
        $this->assertSame(7, $this->account->broadcast_daily_limit);
    }

    #[Test]
    public function test_phone_number_name_update_records_the_approved_display_name(): void
    {
        $response = $this->postSignedPayload($this->envelope(
            'phone_number_name_update',
            [
                'display_phone_number' => self::PHONE_NUMBER,
                'decision' => 'APPROVED',
                'requested_verified_name' => 'Approved Gym Name',
                'rejection_reason' => null,
            ],
        ));

        $response->assertOk();

        $this->phone->refresh();

        $this->assertSame('Approved Gym Name', $this->phone->friendly_name);
        $this->assertNull($this->phone->quality_rating);
        $this->account->refresh();
        $this->assertSame(7, $this->account->broadcast_daily_limit);
    }

    #[Test]
    public function test_phone_number_quality_update_persists_the_quality_rating_only(): void
    {
        $response = $this->postSignedPayload($this->envelope(
            'phone_number_quality_update',
            [
                'display_phone_number' => self::PHONE_NUMBER,
                'event' => 'QUALITY_UPDATE',
                'quality_rating' => 'RED',
            ],
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->phone->refresh();
        $this->account->refresh();

        $this->assertSame(WhatsAppPhoneNumberQualityRatingEnum::RED, $this->phone->quality_rating);
        $this->assertSame('Old Display Name', $this->phone->friendly_name);
        $this->assertNull($this->account->provider_messaging_limit_tier);
        $this->assertSame(7, $this->account->broadcast_daily_limit);
        $this->assertSame('manual', $this->account->broadcast_limit_source);
    }

    #[Test]
    public function test_business_capability_update_persists_the_provider_messaging_limit_tier_only(): void
    {
        $response = $this->postSignedPayload($this->envelope(
            'business_capability_update',
            ['max_daily_conversations_per_business' => 'TIER_2K'],
        ));

        $response->assertOk();

        $this->account->refresh();
        $this->phone->refresh();

        $this->assertSame(WhatsAppMessagingLimitTierEnum::TIER_2K, $this->account->provider_messaging_limit_tier);
        $this->assertNull($this->phone->quality_rating);
        $this->assertSame(7, $this->account->broadcast_daily_limit);
        $this->assertSame('manual', $this->account->broadcast_limit_source);
        $this->assertSame(30, $this->account->broadcast_cooldown_minutes);
    }

    #[Test]
    public function test_missing_signature_is_rejected_and_changes_nothing(): void
    {
        $json = (string) json_encode($this->envelope('account_review_update', ['decision' => 'APPROVED']));

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => strlen($json)],
            $json,
        );

        $response->assertUnauthorized();
        $this->account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::PENDING, $this->account->status);
    }

    #[Test]
    public function test_invalid_signature_is_rejected_and_changes_nothing(): void
    {
        $json = (string) json_encode($this->envelope('account_review_update', ['decision' => 'APPROVED']));

        $response = $this->call(
            'POST',
            '/api/webhooks/whatsapp/templates-status',
            [],
            [],
            [],
            [
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . hash_hmac('sha256', $json, 'another_tenants_secret'),
                'CONTENT_TYPE' => 'application/json',
                'CONTENT_LENGTH' => strlen($json),
            ],
            $json,
        );

        $response->assertUnauthorized();
        $this->account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::PENDING, $this->account->status);
    }

    #[Test]
    public function test_signed_payload_for_another_tenants_phone_cannot_change_this_gym(): void
    {
        $otherGym = Gym::factory()->create();
        $otherAccount = WhatsAppAccount::query()->create([
            'gym_id' => $otherGym->id,
            'waba_id' => 'other_tenants_waba',
            'status' => WhatsAppAccountStatusEnum::PENDING,
        ]);
        $otherPhone = WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $otherAccount->id,
            'phone_number' => '+14155559999',
            'phone_number_sid' => 'PNotherphone',
            'country_code' => 'US',
            'waba_phone_number_id' => 'other_phone_id',
            'friendly_name' => 'Other Gym Name',
            'status' => 'active',
            'type' => 'local',
        ]);

        $response = $this->postSignedPayload($this->envelope(
            'phone_number_name_update',
            [
                'phone_number_id' => 'other_phone_id',
                'display_phone_number' => '14155559999',
                'decision' => 'APPROVED',
                'requested_verified_name' => 'Hijacked Name',
            ],
        ));

        $response->assertOk();

        $this->phone->refresh();
        $otherPhone->refresh();

        $this->assertSame('Old Display Name', $this->phone->friendly_name);
        $this->assertSame('Other Gym Name', $otherPhone->friendly_name);
    }

    #[Test]
    public function test_duplicate_review_verdict_changes_nothing(): void
    {
        $payload = $this->envelope('account_review_update', ['decision' => 'APPROVED'], self::EVENT_TIME);

        $this->postSignedPayload($payload)->assertOk();

        $this->account->refresh();
        $firstSyncedAt = $this->account->status_synced_at?->toDateTimeString();
        $firstUpdatedAt = $this->account->updated_at?->toDateTimeString();
        $this->assertNotNull($firstSyncedAt);

        $this->postSignedPayload($payload)->assertOk();

        $this->account->refresh();

        $this->assertSame(WhatsAppAccountStatusEnum::ACTIVE, $this->account->status);
        $this->assertSame($firstSyncedAt, $this->account->status_synced_at?->toDateTimeString());
        $this->assertSame($firstUpdatedAt, $this->account->updated_at?->toDateTimeString());
    }

    #[Test]
    public function test_out_of_order_review_verdict_does_not_downgrade_newer_state(): void
    {
        $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'REJECTED'],
            self::EVENT_TIME + 600,
        ))->assertOk();

        $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'APPROVED'],
            self::EVENT_TIME,
        ))->assertOk();

        $this->account->refresh();

        $this->assertSame(WhatsAppAccountStatusEnum::REJECTED, $this->account->status);
        $this->assertSame(
            self::EVENT_TIME + 600,
            $this->account->status_synced_at?->getTimestamp(),
        );
    }

    #[Test]
    public function test_unrelated_account_fact_events_keep_independent_ordering(): void
    {
        $newerTime = self::EVENT_TIME + 600;

        $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'REJECTED'],
            $newerTime,
        ))->assertOk();

        $this->postSignedPayload($this->envelope(
            'account_update',
            [
                'event' => 'PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE',
                'partner_client_certification_info' => ['status' => 'APPROVED'],
            ],
            self::EVENT_TIME,
        ))->assertOk();

        $this->account->refresh();

        $this->assertSame(WhatsAppAccountStatusEnum::REJECTED, $this->account->status);
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::VERIFIED, $this->account->verification_status);
        $this->assertSame($newerTime, $this->account->status_synced_at?->getTimestamp());
        $this->assertSame(self::EVENT_TIME, $this->account->verification_status_synced_at?->getTimestamp());
    }

    #[Test]
    public function test_out_of_order_phone_facts_keep_independent_ordering(): void
    {
        $newerTime = self::EVENT_TIME + 600;

        $this->postSignedPayload($this->envelope(
            'phone_number_quality_update',
            ['display_phone_number' => self::PHONE_NUMBER, 'quality_rating' => 'GREEN'],
            $newerTime,
        ))->assertOk();

        $this->postSignedPayload($this->envelope(
            'phone_number_name_update',
            [
                'display_phone_number' => self::PHONE_NUMBER,
                'decision' => 'APPROVED',
                'requested_verified_name' => 'Older Approved Name',
            ],
            self::EVENT_TIME,
        ))->assertOk();

        $this->phone->refresh();

        $this->assertSame(WhatsAppPhoneNumberQualityRatingEnum::GREEN, $this->phone->quality_rating);
        $this->assertSame('Older Approved Name', $this->phone->friendly_name);
        $this->assertSame($newerTime, $this->phone->quality_rating_synced_at?->getTimestamp());
        $this->assertSame(self::EVENT_TIME, $this->phone->friendly_name_synced_at?->getTimestamp());
    }

    #[Test]
    public function test_stale_review_verdict_webhook_does_not_overwrite_newer_polling_state(): void
    {
        Notification::fake();

        $this->account->forceFill([
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'meta_access_token' => 'EAABTESTTOKEN',
        ])->save();

        /** @var MetaWhatsAppProvider&Mockery\MockInterface $provider */
        $provider = Mockery::mock(MetaWhatsAppProvider::class);
        $provider->shouldReceive('getWabaDetails')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'name' => 'Polled WABA',
                    'account_review_status' => 'REJECTED',
                    'business_verification_status' => 'NOT_VERIFIED',
                ],
            ]);
        $provider->shouldReceive('syncWabaPhoneNumbers')->andReturn(['success' => true]);
        WhatsAppProviderFactory::setTestProvider($this->gym->id, $provider);

        try {
            (new SyncWabaStatus($this->account->id))->handle();
        } finally {
            WhatsAppProviderFactory::clearTestProviders();
        }

        $this->account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::REJECTED, $this->account->status);
        $this->assertNotNull($this->account->status_synced_at);

        $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'APPROVED'],
            now()->subHour()->getTimestamp(),
        ))->assertOk();

        $this->account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::REJECTED, $this->account->status);
    }

    #[Test]
    public function test_stale_messaging_limit_webhook_does_not_overwrite_newer_polling_state(): void
    {
        Notification::fake();

        $this->account->forceFill([
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'meta_access_token' => 'EAABTESTTOKEN',
        ])->save();

        Http::fake([
            '*' => Http::response([
                'id' => self::PHONE_ID,
                'whatsapp_business_manager_messaging_limit' => 'TIER_2K',
            ]),
        ]);

        $result = (new BroadcastLimitSyncService())->syncAccount($this->account->refresh());
        $this->assertTrue($result['success']);

        $this->account->refresh();
        $this->assertSame(WhatsAppMessagingLimitTierEnum::TIER_2K, $this->account->provider_messaging_limit_tier);
        $this->assertNotNull($this->account->provider_messaging_limit_tier_synced_at);

        $this->postSignedPayload($this->envelope(
            'business_capability_update',
            ['max_daily_conversations_per_business' => 'TIER_50'],
            now()->subHour()->getTimestamp(),
        ))->assertOk();

        $this->account->refresh();
        $this->assertSame(WhatsAppMessagingLimitTierEnum::TIER_2K, $this->account->provider_messaging_limit_tier);
        $this->assertSame(2000, $this->account->broadcast_daily_limit);
    }

    #[Test]
    public function test_stale_phone_webhook_does_not_overwrite_newer_polling_state(): void
    {
        Notification::fake();

        $this->account->forceFill([
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'meta_access_token' => 'EAABTESTTOKEN',
        ])->save();

        /** @var MetaApiClient&Mockery\MockInterface $apiMock */
        $apiMock = Mockery::mock(MetaApiClient::class);
        $apiMock->shouldReceive('get')
            ->once()
            ->with('/' . self::WABA_ID . '/phone_numbers', Mockery::type('array'), 'EAABTESTTOKEN')
            ->andReturn([
                'success' => true,
                'data' => [
                    'data' => [
                        [
                            'id' => self::PHONE_ID,
                            'display_phone_number' => self::PHONE_NUMBER,
                            'verified_name' => 'Polled Name',
                            'status' => 'CONNECTED',
                            'quality_score' => 'RED',
                        ],
                    ],
                ],
            ]);

        $service = new MetaWabaService(new MetaContext($this->gym->id), $apiMock);
        $result = $service->syncWabaPhoneNumbers($this->gym->id, self::WABA_ID, 'EAABTESTTOKEN');
        $this->assertTrue($result['success']);

        $this->phone->refresh();
        $this->assertSame('Polled Name', $this->phone->friendly_name);
        $this->assertSame(WhatsAppPhoneNumberQualityRatingEnum::RED, $this->phone->quality_rating);
        $this->assertNotNull($this->phone->friendly_name_synced_at);
        $this->assertNotNull($this->phone->quality_rating_synced_at);

        $staleTime = now()->subHour()->getTimestamp();

        $this->postSignedPayload($this->envelope(
            'phone_number_quality_update',
            ['display_phone_number' => self::PHONE_NUMBER, 'quality_rating' => 'GREEN'],
            $staleTime,
        ))->assertOk();

        $this->postSignedPayload($this->envelope(
            'phone_number_name_update',
            [
                'display_phone_number' => self::PHONE_NUMBER,
                'decision' => 'APPROVED',
                'requested_verified_name' => 'Old Name',
            ],
            $staleTime,
        ))->assertOk();

        $this->phone->refresh();
        $this->assertSame('Polled Name', $this->phone->friendly_name);
        $this->assertSame(WhatsAppPhoneNumberQualityRatingEnum::RED, $this->phone->quality_rating);
    }

    #[Test]
    public function test_out_of_order_quality_rating_does_not_downgrade_newer_state(): void
    {
        $this->postSignedPayload($this->envelope(
            'phone_number_quality_update',
            ['display_phone_number' => self::PHONE_NUMBER, 'quality_rating' => 'GREEN'],
            self::EVENT_TIME + 600,
        ))->assertOk();

        $this->postSignedPayload($this->envelope(
            'phone_number_quality_update',
            ['display_phone_number' => self::PHONE_NUMBER, 'quality_rating' => 'RED'],
            self::EVENT_TIME,
        ))->assertOk();

        $this->phone->refresh();

        $this->assertSame(WhatsAppPhoneNumberQualityRatingEnum::GREEN, $this->phone->quality_rating);
    }

    #[Test]
    public function test_out_of_order_messaging_limit_does_not_downgrade_newer_state(): void
    {
        $this->postSignedPayload($this->envelope(
            'business_capability_update',
            ['max_daily_conversations_per_business' => 'TIER_100K'],
            self::EVENT_TIME + 600,
        ))->assertOk();

        $this->postSignedPayload($this->envelope(
            'business_capability_update',
            ['max_daily_conversations_per_business' => 'TIER_50'],
            self::EVENT_TIME,
        ))->assertOk();

        $this->account->refresh();

        $this->assertSame(WhatsAppMessagingLimitTierEnum::TIER_100K, $this->account->provider_messaging_limit_tier);
        $this->assertSame(7, $this->account->broadcast_daily_limit);
    }

    #[Test]
    public function test_signed_payload_with_no_actionable_event_dispatches_no_work(): void
    {
        Queue::fake();

        $response = $this->postSignedPayload($this->envelope(
            'account_update',
            ['event' => 'MM_LITE_TERMS_SIGNED'],
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        Queue::assertNothingPushed();

        $this->account->refresh();
        $this->assertNull($this->account->status_synced_at);
    }

    #[Test]
    public function test_unrecognized_verification_value_is_ignored_without_changing_waba_verification(): void
    {
        Notification::fake();
        Queue::fake();

        $response = $this->postSignedPayload($this->envelope(
            'account_update',
            [
                'event' => 'PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE',
                'partner_client_certification_info' => ['status' => 'FUTURE_META_STATUS'],
            ],
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->account->refresh();
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED, $this->account->verification_status);
        $this->assertNull($this->account->verification_status_synced_at);

        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_verification_event_without_a_status_value_is_acknowledged_without_changing_waba_verification(): void
    {
        Notification::fake();
        Queue::fake();

        $response = $this->postSignedPayload($this->envelope(
            'account_update',
            [
                'event' => 'PARTNER_CLIENT_CERTIFICATION_STATUS_UPDATE',
                'partner_client_certification_info' => [],
            ],
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->account->refresh();
        $this->assertSame(WhatsAppAccountVerificationStatusEnum::NOT_VERIFIED, $this->account->verification_status);
        $this->assertNull($this->account->verification_status_synced_at);

        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    #[Test]
    public function test_unknown_waba_id_is_acknowledged_and_logged_with_the_id_masked(): void
    {
        $unknownWabaId = 'unknown_waba_identifier';
        $records = $this->captureLogs();

        $response = $this->postSignedPayload($this->envelope(
            'account_review_update',
            ['decision' => 'APPROVED'],
            self::EVENT_TIME,
            $unknownWabaId,
        ));

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $this->account->refresh();
        $this->assertSame(WhatsAppAccountStatusEnum::PENDING, $this->account->status);

        $warning = $this->logContext($records, 'WhatsApp account state: unknown WABA id');
        $this->assertNotNull($warning, 'No masked log entry for the unknown WABA id.');
        $this->assertNotSame($unknownWabaId, $warning['waba_id'] ?? null);
        $this->assertStringContainsString('*', (string) ($warning['waba_id'] ?? ''));
        $this->assertLogContainsNoSecretsOrRawPayload($records, $unknownWabaId);
    }

    #[Test]
    public function test_unknown_phone_number_is_acknowledged_and_logged_with_the_number_masked(): void
    {
        $records = $this->captureLogs();

        $response = $this->postSignedPayload($this->envelope(
            'phone_number_quality_update',
            [
                'display_phone_number' => '14155550000',
                'quality_rating' => 'RED',
            ],
        ));

        $response->assertOk();

        $this->phone->refresh();
        $this->assertNull($this->phone->quality_rating);

        $warning = $this->logContext($records, 'WhatsApp account state: unknown phone number');
        $this->assertNotNull($warning, 'No masked log entry for the unknown phone number.');
        $this->assertNotSame('14155550000', $warning['phone_number'] ?? null);
        $this->assertStringContainsString('*', (string) ($warning['phone_number'] ?? ''));
        $this->assertLogContainsNoSecretsOrRawPayload($records, '14155550000');
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function envelope(
        string $field,
        array $value,
        int $time = self::EVENT_TIME,
        string $wabaId = self::WABA_ID,
    ): array {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => $wabaId,
                    'time' => $time,
                    'changes' => [
                        [
                            'field' => $field,
                            'value' => $value,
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
    private function logContext(ArrayObject $records, string $message): ?array
    {
        foreach ($records as $record) {
            if ($record['message'] === $message) {
                return $record['context'];
            }
        }

        return null;
    }

    /**
     * @param  ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>  $records
     */
    private function assertLogContainsNoSecretsOrRawPayload(ArrayObject $records, string $rawIdentifier): void
    {
        $forbidden = [
            $rawIdentifier,
            self::APP_SECRET,
            self::PHONE_NUMBER,
            'sha256=',
        ];

        $encoded = json_encode($records->getArrayCopy());
        $this->assertIsString($encoded);

        foreach ($forbidden as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }
}
