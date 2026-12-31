<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class SubscribeWhatsAppWabasCommandTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_report_only_mode_sends_no_post_and_makes_no_writes(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gym = Gym::factory()->create();
        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-1',
            'meta_access_token' => 'tok-1',
            'webhook_subscribed_at' => null,
        ]);

        Http::fake([
            '*/waba-1/subscribed_apps' => Http::response(['data' => []], 200),
        ]);

        $this->artisan('whatsapp:subscribe-wabas')
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Already subscribed: 0')
            ->expectsOutputToContain('Subscribed: 0')
            ->assertSuccessful();

        Http::assertNotSent(fn (Request $req): bool => $req->method() === 'POST');
        $this->assertNull($account->fresh()?->webhook_subscribed_at);
    }

    public function test_execute_subscribes_unsubscribed_and_backfills_already_subscribed(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gymNew = Gym::factory()->create();
        $gymAlready = Gym::factory()->create();

        $accountNew = WhatsAppAccount::query()->create([
            'gym_id' => $gymNew->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-new',
            'meta_access_token' => 'tok-new',
            'webhook_subscribed_at' => null,
        ]);

        $accountAlready = WhatsAppAccount::query()->create([
            'gym_id' => $gymAlready->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-already',
            'meta_access_token' => 'tok-already',
            'webhook_subscribed_at' => null,
        ]);

        Http::fake(function (Request $req) {
            if (str_contains($req->url(), '/waba-new/subscribed_apps')) {
                return $req->method() === 'GET'
                    ? Http::response(['data' => []], 200)
                    : Http::response(['success' => true], 200);
            }

            if (str_contains($req->url(), '/waba-already/subscribed_apps')) {
                return Http::response([
                    'data' => [['whatsapp_business_api_data' => ['id' => '847710218291131']]],
                ], 200);
            }

            return Http::response([], 404);
        });

        $this->artisan('whatsapp:subscribe-wabas --execute')
            ->expectsOutputToContain('Eligible: 2')
            ->expectsOutputToContain('Already subscribed: 1')
            ->expectsOutputToContain('Subscribed: 1')
            ->expectsOutputToContain('Failed: 0')
            ->assertSuccessful();

        $this->assertNotNull($accountNew->fresh()?->webhook_subscribed_at);
        $this->assertNotNull($accountAlready->fresh()?->webhook_subscribed_at);
        Http::assertNotSent(fn (Request $req): bool => $req->method() === 'POST' && str_contains($req->url(), '/waba-already/subscribed_apps'));
    }

    public function test_gym_option_filters_to_single_gym_and_rejects_invalid_values(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gymA = Gym::factory()->create();
        $gymB = Gym::factory()->create();

        $accountA = WhatsAppAccount::query()->create([
            'gym_id' => $gymA->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-a',
            'meta_access_token' => 'tok-a',
            'webhook_subscribed_at' => null,
        ]);

        $accountB = WhatsAppAccount::query()->create([
            'gym_id' => $gymB->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-b',
            'meta_access_token' => 'tok-b',
            'webhook_subscribed_at' => null,
        ]);

        Http::fake(function (Request $req) {
            return $req->method() === 'GET'
                ? Http::response(['data' => []], 200)
                : Http::response(['success' => true], 200);
        });

        $this->artisan("whatsapp:subscribe-wabas --execute --gym={$gymA->id}")
            ->expectsOutputToContain('Eligible: 1')
            ->expectsOutputToContain('Subscribed: 1')
            ->assertSuccessful();

        $this->assertNotNull($accountA->fresh()?->webhook_subscribed_at);
        $this->assertNull($accountB->fresh()?->webhook_subscribed_at);

        $this->artisan('whatsapp:subscribe-wabas --gym=abc')->assertFailed();
        $this->artisan('whatsapp:subscribe-wabas --gym=0')->assertFailed();
    }

    public function test_failed_post_increments_failed_and_continues(): void
    {
        config()->set('services.meta.app_id', '847710218291131');
        $gymFail = Gym::factory()->create();
        $gymOk = Gym::factory()->create();

        $accountFail = WhatsAppAccount::query()->create([
            'gym_id' => $gymFail->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-fail',
            'meta_access_token' => 'tok-fail',
            'webhook_subscribed_at' => null,
        ]);

        $accountOk = WhatsAppAccount::query()->create([
            'gym_id' => $gymOk->id,
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'waba_id' => 'waba-ok',
            'meta_access_token' => 'tok-ok',
            'webhook_subscribed_at' => null,
        ]);

        Http::fake(function (Request $req) {
            if ($req->method() === 'GET') {
                return Http::response(['data' => []], 200);
            }

            if (str_contains($req->url(), '/waba-fail/subscribed_apps')) {
                return Http::response(['error' => ['message' => 'Denied']], 403);
            }

            return Http::response(['success' => true], 200);
        });

        $this->artisan('whatsapp:subscribe-wabas --execute')
            ->expectsOutputToContain('Subscribed: 1')
            ->expectsOutputToContain('Failed: 1')
            ->assertSuccessful();

        $this->assertNull($accountFail->fresh()?->webhook_subscribed_at);
        $this->assertNotNull($accountOk->fresh()?->webhook_subscribed_at);
    }
}
