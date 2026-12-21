<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

final class WhatsAppWebhookHealth extends Command
{
    protected $signature = 'whatsapp:webhook-health
        {--url= : Callback URL to check instead of the configured application URL}
        {--check : Perform a GET verification request against the callback URL}';

    protected $description = 'Report Meta WhatsApp webhook configuration and optionally verify the callback URL.';

    public function handle(): int
    {
        $appSecret = (string) config('services.meta.app_secret');
        $verifyToken = (string) config('services.meta.webhook_verify_token');
        $deliveryStatusSubscribed = (bool) config('services.meta.webhook_delivery_status_subscribed');
        $callbackUrl = (string) ($this->option('url') ?: url('/api/webhooks/whatsapp/templates-status'));

        $this->table(['Check', 'Result', 'What it means'], [
            [
                'META_APP_SECRET',
                $appSecret !== '' ? 'SET' : 'MISSING',
                $appSecret !== '' ? 'Webhook signatures can be verified.' : 'Webhook POSTs return 500 until this is set.',
            ],
            [
                'META_WHATSAPP_WEBHOOK_VERIFY_TOKEN',
                $verifyToken !== '' ? 'SET' : 'MISSING',
                $verifyToken !== '' ? 'Meta GET verification can pass.' : 'Meta verification returns 403 until this is set.',
            ],
            [
                'Callback URL',
                $callbackUrl,
                'Set this in Meta App Dashboard -> WhatsApp -> Configuration.',
            ],
            [
                'DELIVERY STATUS FIELD',
                $deliveryStatusSubscribed ? 'SUBSCRIBED' : 'NOT SUBSCRIBED',
                $deliveryStatusSubscribed
                    ? 'The messages field is subscribed; delivery callbacks can arrive.'
                    : 'Subscribe to the messages field in the Meta App Dashboard; delivery callbacks will not arrive otherwise. Also subscribe to message_template_status_update for templates.',
            ],
        ]);

        if ($deliveryStatusSubscribed) {
            $this->info('Delivery status field (messages) is subscribed.');
        } else {
            $this->warn('Delivery status field (messages) is not subscribed; subscribe to the messages field in the Meta App Dashboard.');
        }

        $configHealthy = $appSecret !== '' && $verifyToken !== '' && $deliveryStatusSubscribed;

        if (! $this->option('check')) {
            return $configHealthy ? self::SUCCESS : self::FAILURE;
        }

        if ($verifyToken === '') {
            $this->error('Cannot verify the callback URL without META_WHATSAPP_WEBHOOK_VERIFY_TOKEN.');

            return self::FAILURE;
        }

        $challenge = (string) random_int(100000, 999999);

        try {
            $response = Http::timeout(10)->get($callbackUrl, [
                'hub_mode' => 'subscribe',
                'hub_verify_token' => $verifyToken,
                'hub_challenge' => $challenge,
            ]);
        } catch (Throwable $e) {
            // Never echo the exception message: connection exceptions include the
            // request URL, whose query string carries hub_verify_token.
            $this->error(sprintf(
                'Verification request failed (%s). Details suppressed to avoid leaking the webhook verify token.',
                $e::class,
            ));

            return self::FAILURE;
        }

        if (! ($response->successful() && trim($response->body()) === $challenge)) {
            $this->error('Verification FAILED (HTTP ' . $response->status() . ').');
            $this->line('The callback URL must be public and HTTPS, and its token must match the live environment.');

            return self::FAILURE;
        }

        $this->info('Verification OK');

        if (! $configHealthy) {
            $this->error('Webhook health check FAILED: required configuration or the delivery status field subscription is missing.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
