<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * Public WhatsApp webhook routes must stay available for signed provider
 * traffic while still resisting unauthenticated floods.
 */
class WhatsAppWebhookThrottleTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.meta.app_secret', 'test_app_secret');
        Config::set('services.whatsapp.webhook_throttle_per_minute', 600);
        Config::set('services.whatsapp.webhook_invalid_throttle_per_minute', 20);

        RateLimiter::clear('whatsapp-webhook-invalid:127.0.0.1');
    }

    #[Test]
    public function meta_messages_endpoint_applies_the_global_webhook_limit(): void
    {
        Config::set('services.whatsapp.webhook_throttle_per_minute', 2);

        $this->postJson('/api/webhooks/whatsapp/messages', [])->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/messages', [])->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/messages', [])->assertStatus(429);
    }

    #[Test]
    public function meta_templates_status_endpoint_applies_the_global_webhook_limit(): void
    {
        Config::set('services.whatsapp.webhook_throttle_per_minute', 2);

        $this->postJson('/api/webhooks/whatsapp/templates-status', [])->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/templates-status', [])->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/templates-status', [])->assertStatus(429);
    }

    #[Test]
    public function twilio_status_endpoint_applies_the_global_webhook_limit(): void
    {
        Config::set('services.whatsapp.webhook_throttle_per_minute', 2);

        $payload = ['MessageSid' => 'SM123', 'MessageStatus' => 'delivered'];

        $this->post('/api/webhooks/twilio/status', $payload)->assertForbidden();
        $this->post('/api/webhooks/twilio/status', $payload)->assertForbidden();
        $this->post('/api/webhooks/twilio/status', $payload)->assertStatus(429);
    }

    #[Test]
    public function meta_messages_endpoint_throttles_only_invalid_signatures(): void
    {
        Config::set('services.whatsapp.webhook_throttle_per_minute', 600);
        Config::set('services.whatsapp.webhook_invalid_throttle_per_minute', 2);

        $headers = ['X-Hub-Signature-256' => 'sha256=invalid'];

        $this->postJson('/api/webhooks/whatsapp/messages', [], $headers)->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/messages', [], $headers)->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/messages', [], $headers)->assertStatus(429);
    }

    #[Test]
    public function meta_templates_status_endpoint_throttles_only_invalid_signatures(): void
    {
        Config::set('services.whatsapp.webhook_throttle_per_minute', 600);
        Config::set('services.whatsapp.webhook_invalid_throttle_per_minute', 2);

        $headers = ['X-Hub-Signature-256' => 'sha256=invalid'];

        $this->postJson('/api/webhooks/whatsapp/templates-status', [], $headers)->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/templates-status', [], $headers)->assertUnauthorized();
        $this->postJson('/api/webhooks/whatsapp/templates-status', [], $headers)->assertStatus(429);
    }

    #[Test]
    public function twilio_status_endpoint_throttles_only_invalid_signatures(): void
    {
        Config::set('services.whatsapp.webhook_throttle_per_minute', 600);
        Config::set('services.whatsapp.webhook_invalid_throttle_per_minute', 2);

        $payload = ['MessageSid' => 'SM123', 'MessageStatus' => 'delivered'];
        $headers = ['X-Twilio-Signature' => 'invalid'];

        $this->post('/api/webhooks/twilio/status', $payload, $headers)->assertForbidden();
        $this->post('/api/webhooks/twilio/status', $payload, $headers)->assertForbidden();
        $this->post('/api/webhooks/twilio/status', $payload, $headers)->assertStatus(429);
    }
}
