<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppPhoneNumberStatusEnum;
use App\Enums\WhatsAppPhoneNumberTypesEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\Gym;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WhatsAppWebhookHealthCommandTest extends TestCase
{
    #[Test]
    public function it_reports_missing_configuration(): void
    {
        Config::set('services.meta.app_secret', '');
        Config::set('services.meta.webhook_verify_token', '');

        $this->artisan('whatsapp:webhook-health')
            ->assertFailed()
            ->expectsOutputToContain('META_APP_SECRET')
            ->expectsOutputToContain('MISSING');
    }

    #[Test]
    public function it_verifies_the_callback_url_when_requested(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', true);

        Http::fake(function ($request) {
            return Http::response($request['hub_challenge'], 200);
        });

        $this->artisan('whatsapp:webhook-health', [
            '--check' => true,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('Verification OK');

        Http::assertSent(fn ($request): bool => str_starts_with(
            $request->url(),
            'https://example.test/api/webhooks/whatsapp/templates-status'
        )
            && $request['hub_mode'] === 'subscribe'
            && $request['hub_verify_token'] === 'verify-token');
    }

    #[Test]
    public function it_reports_a_failed_verification(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');

        Http::fake([
            '*' => Http::response('wrong-challenge', 200),
        ]);

        $this->artisan('whatsapp:webhook-health', [
            '--check' => true,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ])
            ->assertFailed()
            ->expectsOutputToContain('Verification FAILED');
    }

    #[Test]
    public function it_reports_a_missing_delivery_status_subscription(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', false);

        $this->artisan('whatsapp:webhook-health')
            ->assertFailed()
            ->expectsOutputToContain('DELIVERY STATUS FIELD')
            ->expectsOutputToContain('Delivery status field (messages) is not subscribed')
            ->expectsOutputToContain('Meta App Dashboard');
    }

    #[Test]
    public function it_fails_a_callback_check_when_the_delivery_status_field_is_not_subscribed(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', false);

        Http::fake(function ($request) {
            return Http::response($request['hub_challenge'], 200);
        });

        $this->artisan('whatsapp:webhook-health', [
            '--check' => true,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ])
            ->assertFailed()
            ->expectsOutputToContain('Verification OK')
            ->expectsOutputToContain('Webhook health check FAILED');
    }

    #[Test]
    public function it_reports_when_the_delivery_status_subscription_is_not_recorded(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', null);

        $exitCode = Artisan::call('whatsapp:webhook-health');
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('DELIVERY STATUS FIELD', $output);
        $this->assertStringContainsString('NOT RECORDED', $output);
        $this->assertStringContainsString('subscription is not recorded', $output);
        $this->assertStringContainsString('META_WEBHOOK_DELIVERY_STATUS_SUBSCRIBED', $output);
        $this->assertStringContainsString('Meta App Dashboard', $output);
        $this->assertStringNotContainsString('is not subscribed', $output);
        $this->assertStringNotContainsString('NOT SUBSCRIBED', $output);
    }

    #[Test]
    public function it_fails_a_callback_check_when_the_delivery_status_subscription_is_not_recorded(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', null);

        Http::fake(function ($request) {
            return Http::response($request['hub_challenge'], 200);
        });

        $this->artisan('whatsapp:webhook-health', [
            '--check' => true,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ])
            ->assertFailed()
            ->expectsOutputToContain('Verification OK')
            ->expectsOutputToContain('Webhook health check FAILED');
    }

    #[Test]
    public function it_reports_when_the_delivery_status_field_is_subscribed(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', true);

        $this->artisan('whatsapp:webhook-health', [
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('DELIVERY STATUS FIELD')
            ->expectsOutputToContain('Delivery status field (messages) is subscribed.')
            ->doesntExpectOutputToContain('is not subscribed');
    }

    #[Test]
    public function it_does_not_leak_the_verify_token_when_the_request_fails(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'super-secret-token');

        Http::fake(function (): void {
            throw new ConnectionException(
                'cURL error 28: Failed to connect to '
                . 'https://example.test/api/webhooks/whatsapp/templates-status'
                . '?hub_verify_token=super-secret-token'
            );
        });

        $exitCode = Artisan::call('whatsapp:webhook-health', [
            '--check' => true,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ]);

        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString(ConnectionException::class, $output);
        $this->assertStringContainsString('Details suppressed', $output);
        $this->assertStringNotContainsString('super-secret-token', $output);
    }

    #[Test]
    public function it_flags_a_localhost_callback_url_as_unreachable_by_meta(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', true);

        $exitCode = Artisan::call('whatsapp:webhook-health', [
            '--url' => 'http://127.0.0.1:8000/api/webhooks/whatsapp/templates-status',
        ]);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('CALLBACK REACHABILITY', $output);
        $this->assertStringContainsString('LOCALHOST (NOT PUBLIC)', $output);
        $this->assertStringContainsString('Meta cannot deliver webhooks to localhost', $output);
    }

    #[Test]
    public function it_reports_masked_meta_phone_and_history_diagnostics_with_meta_option(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', true);
        Config::set('services.meta.app_id', '847710218291131');

        $gym = Gym::factory()->create();
        $phoneDigits = '9184692' . str_pad((string) $gym->id, 8, '0', STR_PAD_LEFT);
        $phone = '+' . $phoneDigits;
        $displayPhone = '+91 84692 ' . substr($phoneDigits, -6);
        $phoneNumberId = '1370412599' . str_pad((string) $gym->id, 6, '0', STR_PAD_LEFT);

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => '1090170190377580',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);
        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => $phone,
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        Http::fake([
            '*/debug_token*' => Http::response([
                'data' => [
                    'is_valid' => true,
                    'scopes' => ['whatsapp_business_management', 'whatsapp_business_messaging'],
                    'granular_scopes' => [
                        ['scope' => 'whatsapp_business_management', 'target_ids' => ['1090170190377580']],
                    ],
                ],
            ], 200),
            '*/' . $phoneNumberId . '?*' => Http::response([
                'id' => $phoneNumberId,
                'display_phone_number' => $displayPhone,
                'code_verification_status' => 'EXPIRED',
                'status' => 'CONNECTED',
            ], 200),
            '*/message_history*' => Http::response(['data' => []], 200),
        ]);

        $exitCode = Artisan::call('whatsapp:webhook-health', [
            '--meta' => true,
            '--gym' => $gym->id,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('META PHONE VERIFICATION', $output);
        $this->assertStringContainsString('EXPIRED', $output);
        $this->assertStringContainsString('META MESSAGE HISTORY', $output);
        $this->assertStringContainsString('EMPTY', $output);
        $this->assertStringContainsString('META TOKEN SCOPES', $output);
        $this->assertStringContainsString('whatsapp_business_management', $output);
        $this->assertStringNotContainsString('EAABTESTTOKEN', $output);
        $this->assertStringNotContainsString($displayPhone, $output);
        $this->assertStringNotContainsString($phone, $output);
        $this->assertStringContainsString('***' . substr($phoneDigits, -4), $output);
        $this->assertStringNotContainsString('1090170190377580', $output);
        $this->assertStringContainsString('***7580', $output);
    }

    #[Test]
    public function it_explains_expired_meta_phone_verification_as_a_delivery_blocker(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', true);
        Config::set('services.meta.app_id', '847710218291131');

        $gym = Gym::factory()->create();
        $phoneDigits = '9184692' . str_pad((string) $gym->id, 8, '0', STR_PAD_LEFT);
        $phoneNumberId = '1370412599' . str_pad((string) $gym->id, 6, '0', STR_PAD_LEFT);

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => '1090170190377580',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);
        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => '+' . $phoneDigits,
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        Http::fake([
            '*/debug_token*' => Http::response(['data' => ['is_valid' => true]], 200),
            '*/' . $phoneNumberId . '?*' => Http::response([
                'id' => $phoneNumberId,
                'display_phone_number' => '+91 84692 ' . substr($phoneDigits, -6),
                'code_verification_status' => 'EXPIRED',
                'name_status' => 'AVAILABLE_WITHOUT_REVIEW',
                'status' => 'CONNECTED',
            ], 200),
            '*/message_history*' => Http::response(['data' => []], 200),
        ]);

        Artisan::call('whatsapp:webhook-health', [
            '--meta' => true,
            '--gym' => $gym->id,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ]);
        $output = Artisan::output();

        $this->assertStringContainsString('EXPIRED', $output);
        $this->assertStringContainsString('NAME STATUS', $output);
        $this->assertStringContainsString('AVAILABLE_WITHOUT_REVIEW', $output);
        $this->assertStringContainsString('request_code', $output);
        $this->assertStringContainsString('verify_code', $output);
        $this->assertStringContainsString('delivery', $output);
    }

    #[Test]
    public function it_reports_meta_lookup_failures_without_mislabeling_the_token(): void
    {
        Config::set('services.meta.app_secret', 'secret');
        Config::set('services.meta.webhook_verify_token', 'verify-token');
        Config::set('services.meta.webhook_delivery_status_subscribed', true);
        Config::set('services.meta.app_id', '847710218291131');

        $gym = Gym::factory()->create();
        $phoneDigits = '9184692' . str_pad((string) $gym->id, 8, '0', STR_PAD_LEFT);
        $phone = '+' . $phoneDigits;
        $phoneNumberId = '1370412599' . str_pad((string) $gym->id, 6, '0', STR_PAD_LEFT);

        $account = WhatsAppAccount::query()->create([
            'gym_id' => $gym->id,
            'waba_id' => '1090170190377580',
            'meta_access_token' => 'EAABTESTTOKEN',
            'provider_type' => WhatsAppProviderTypeEnum::WABA,
            'status' => WhatsAppAccountStatusEnum::ACTIVE,
        ]);
        WhatsAppPhoneNumber::query()->create([
            'whatsapp_account_id' => $account->id,
            'waba_phone_number_id' => $phoneNumberId,
            'phone_number' => $phone,
            'country_code' => 'IN',
            'status' => WhatsAppPhoneNumberStatusEnum::ACTIVE,
            'type' => WhatsAppPhoneNumberTypesEnum::BUSINESS,
        ]);

        Http::fake([
            '*/debug_token*' => Http::response(['error' => ['message' => 'Invalid app credentials']], 400),
            '*/' . $phoneNumberId . '?*' => Http::response([
                'error' => ['message' => "Failed for {$phone}"],
            ], 500),
            '*/message_history*' => Http::response(['data' => []], 200),
        ]);

        $exitCode = Artisan::call('whatsapp:webhook-health', [
            '--meta' => true,
            '--gym' => $gym->id,
            '--url' => 'https://example.test/api/webhooks/whatsapp/templates-status',
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('META PHONE VERIFICATION', $output);
        $this->assertStringContainsString('ERROR (HTTP 500)', $output);
        $this->assertStringContainsString('META TOKEN', $output);
        $this->assertStringContainsString('UNAVAILABLE', $output);
        $this->assertStringNotContainsString($phone, $output);
        $this->assertStringNotContainsString('EAABTESTTOKEN', $output);
    }
}
