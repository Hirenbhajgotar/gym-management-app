<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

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
}
