<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Meta;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaWabaService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class MetaWabaWebhookSubscriptionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private function makeService(int $gymId): MetaWabaService
    {
        $context = new MetaContext($gymId);
        $api = new MetaApiClient($context);

        return new MetaWabaService($context, $api);
    }

    public function test_is_waba_subscribed_to_app_matches_configured_app_id(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1090170190377580/subscribed_apps' => Http::response([
                'data' => [
                    [
                        'whatsapp_business_api_data' => [
                            'id' => '847710218291131',
                            'name' => 'Fluxfitness',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->isWabaSubscribedToApp('1090170190377580', 'fake-token');

        $this->assertTrue($result['success']);
        $this->assertTrue($result['subscribed']);
    }

    public function test_is_waba_subscribed_to_app_matches_direct_id_shape(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1090170190377580/subscribed_apps' => Http::response([
                'data' => [
                    ['id' => '847710218291131'],
                ],
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->isWabaSubscribedToApp('1090170190377580', 'fake-token');

        $this->assertTrue($result['success']);
        $this->assertTrue($result['subscribed']);
    }

    public function test_is_waba_subscribed_to_app_returns_false_when_only_other_app_subscribed(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1090170190377580/subscribed_apps' => Http::response([
                'data' => [
                    [
                        'whatsapp_business_api_data' => [
                            'id' => '999999999999999',
                            'name' => 'Other App',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->isWabaSubscribedToApp('1090170190377580', 'fake-token');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['subscribed']);
    }

    public function test_is_waba_subscribed_to_app_returns_false_when_empty(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1090170190377580/subscribed_apps' => Http::response(['data' => []], 200),
        ]);

        $result = $this->makeService($gym->id)->isWabaSubscribedToApp('1090170190377580', 'fake-token');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['subscribed']);
    }

    public function test_is_waba_subscribed_to_app_falls_back_to_non_empty_when_app_id_unset(): void
    {
        config()->set('services.meta.app_id', '');
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1090170190377580/subscribed_apps' => Http::response([
                'data' => [['id' => '12345']],
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->isWabaSubscribedToApp('1090170190377580', 'fake-token');

        $this->assertTrue($result['success']);
        $this->assertTrue($result['subscribed']);
    }

    public function test_subscribe_waba_to_app_handles_success_and_failure(): void
    {
        $gym = Gym::factory()->create();

        Http::fake([
            '*/waba-ok/subscribed_apps' => Http::response(['success' => true], 200),
            '*/waba-fail/subscribed_apps' => Http::response([
                'error' => ['message' => 'Permission denied', 'code' => 200],
            ], 403),
        ]);

        $service = $this->makeService($gym->id);

        $ok = $service->subscribeWabaToApp('waba-ok', 'fake-token');
        $this->assertTrue($ok['success']);

        $fail = $service->subscribeWabaToApp('waba-fail', 'fake-token');
        $this->assertFalse($fail['success']);
        $this->assertSame(403, $fail['status']);
        $this->assertStringContainsString('Permission denied', (string) ($fail['error'] ?? ''));

        Http::assertSent(fn (Request $req): bool => $req->method() === 'POST' && str_contains($req->url(), '/waba-ok/subscribed_apps'));
    }

    public function test_connect_manual_waba_subscribes_and_sets_timestamp(): void
    {
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1370412599482188*' => Http::response([
                'id' => '1370412599482188',
                'display_phone_number' => '+918469290865',
                'verified_name' => 'JoyHiren2',
                'status' => 'CONNECTED',
                'quality_score' => 'GREEN',
            ], 200),
            '*/1090170190377580/subscribed_apps' => Http::response(['success' => true], 200),
            '*/1090170190377580*' => Http::response([
                'id' => '1090170190377580',
                'name' => 'JoyHiren2',
                'account_review_status' => 'APPROVED',
                'business_verification_status' => 'verified',
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->connectManualWaba(
            gymId: $gym->id,
            wabaId: '1090170190377580',
            phoneNumber: '+918469290865',
            metaAccessToken: 'fake-token',
            phoneNumberId: '1370412599482188',
        );

        $this->assertTrue($result['success']);
        $this->assertTrue($result['webhook_subscribed']);
        $this->assertArrayNotHasKey('webhook_warning', $result);

        $account = WhatsAppAccount::query()->where('gym_id', $gym->id)->first();
        $this->assertNotNull($account);
        $this->assertNotNull($account->webhook_subscribed_at);
    }

    public function test_connect_manual_waba_does_not_rollback_when_subscribe_fails(): void
    {
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1370412599482188*' => Http::response([
                'id' => '1370412599482188',
                'display_phone_number' => '+918469290865',
                'verified_name' => 'JoyHiren2',
                'status' => 'CONNECTED',
            ], 200),
            '*/1090170190377580/subscribed_apps' => Http::response([
                'error' => ['message' => 'Missing scope', 'code' => 200],
            ], 403),
            '*/1090170190377580*' => Http::response([
                'id' => '1090170190377580',
                'name' => 'JoyHiren2',
                'account_review_status' => 'APPROVED',
                'business_verification_status' => 'verified',
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->connectManualWaba(
            gymId: $gym->id,
            wabaId: '1090170190377580',
            phoneNumber: '+918469290865',
            metaAccessToken: 'fake-token',
            phoneNumberId: '1370412599482188',
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['webhook_subscribed']);
        $this->assertNotEmpty($result['webhook_warning'] ?? null);

        $account = WhatsAppAccount::query()->where('gym_id', $gym->id)->first();
        $this->assertNotNull($account);
        $this->assertSame(WhatsAppProviderTypeEnum::WABA, $account->provider_type);
        $this->assertNull($account->webhook_subscribed_at);
    }

    public function test_complete_embedded_signup_subscribes_and_handles_failure_non_blockingly(): void
    {
        $gymOk = Gym::factory()->create();
        $gymFail = Gym::factory()->create();

        Http::fake([
            '*/phone-1*' => Http::response(['id' => 'phone-1', 'display_phone_number' => '+918469290865'], 200),
            '*/phone-1/register' => Http::response(['success' => true], 200),
            '*/waba-1/subscribed_apps' => Http::response(['success' => true], 200),
            '*/waba-1*' => Http::response(['id' => 'waba-1', 'name' => 'Gym Ok', 'status' => 'APPROVED', 'business_verification_status' => 'verified'], 200),
            '*/phone-2/register' => Http::response(['success' => true], 200),
            '*/phone-2*' => Http::response(['id' => 'phone-2', 'display_phone_number' => '+918469290866'], 200),
            '*/waba-2/subscribed_apps' => Http::response(['error' => ['message' => 'Server error']], 500),
            '*/waba-2*' => Http::response(['id' => 'waba-2', 'name' => 'Gym Fail', 'status' => 'APPROVED', 'business_verification_status' => 'verified'], 200),
        ]);

        $okResult = $this->makeService($gymOk->id)->completeEmbeddedSignup($gymOk->id, 'waba-1', 'tok-1', 'phone-1');
        $this->assertTrue($okResult['success']);
        $this->assertTrue($okResult['webhook_subscribed']);
        $this->assertNotNull(WhatsAppAccount::query()->where('gym_id', $gymOk->id)->value('webhook_subscribed_at'));

        $failResult = $this->makeService($gymFail->id)->completeEmbeddedSignup($gymFail->id, 'waba-2', 'tok-2', 'phone-2');
        $this->assertTrue($failResult['success']);
        $this->assertFalse($failResult['webhook_subscribed']);
        $this->assertNotEmpty($failResult['webhook_warning'] ?? null);
        $this->assertNull(WhatsAppAccount::query()->where('gym_id', $gymFail->id)->value('webhook_subscribed_at'));
    }

    public function test_is_waba_subscribed_to_app_handles_integer_app_id_without_false_positive(): void
    {
        config()->set('services.meta.app_id', 847710218291131);
        $gym = Gym::factory()->create();

        Http::fake([
            '*/1090170190377580/subscribed_apps' => Http::response([
                'data' => [
                    ['whatsapp_business_api_data' => ['id' => '999999999999999']],
                ],
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->isWabaSubscribedToApp('1090170190377580', 'fake-token');

        $this->assertTrue($result['success']);
        $this->assertFalse($result['subscribed']);
    }

    public function test_reconnecting_to_different_waba_clears_stale_webhook_subscribed_at_when_subscribe_fails(): void
    {
        $gym = Gym::factory()->create();
        WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'old-waba',
            'meta_access_token' => 'old-token',
            'webhook_subscribed_at' => now(),
        ]);

        Http::fake([
            '*/new-phone*' => Http::response([
                'id' => 'new-phone',
                'display_phone_number' => '+918469290865',
                'verified_name' => 'New Gym',
                'status' => 'CONNECTED',
            ], 200),
            '*/new-waba/subscribed_apps' => Http::response([
                'error' => ['message' => 'Permission denied'],
            ], 403),
            '*/new-waba*' => Http::response([
                'id' => 'new-waba',
                'name' => 'New Gym',
                'account_review_status' => 'APPROVED',
                'business_verification_status' => 'verified',
            ], 200),
        ]);

        $result = $this->makeService($gym->id)->connectManualWaba(
            gymId: $gym->id,
            wabaId: 'new-waba',
            phoneNumber: '+918469290865',
            metaAccessToken: 'new-token',
            phoneNumberId: 'new-phone',
        );

        $this->assertTrue($result['success']);
        $this->assertFalse($result['webhook_subscribed']);
        $this->assertNull(WhatsAppAccount::query()->where('gym_id', $gym->id)->value('webhook_subscribed_at'));
    }
}
