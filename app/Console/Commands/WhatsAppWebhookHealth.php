<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Meta\MetaWebhookDiagnostics;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

final class WhatsAppWebhookHealth extends Command
{
    protected $signature = 'whatsapp:webhook-health
        {--url= : Callback URL to check instead of the configured application URL}
        {--check : Perform a GET verification request against the callback URL}
        {--meta : Report read-only Meta phone verification, message history availability, and token scopes}
        {--gym= : Gym id for --meta diagnostics (defaults to the first WABA account)}';

    protected $description = 'Report Meta WhatsApp webhook configuration and optionally verify the callback URL.';

    public function handle(): int
    {
        $appSecret = (string) config('services.meta.app_secret');
        $verifyToken = (string) config('services.meta.webhook_verify_token');
        $rawDeliveryStatusSubscribed = config('services.meta.webhook_delivery_status_subscribed');
        $deliveryStatusSubscribed = $rawDeliveryStatusSubscribed === null || $rawDeliveryStatusSubscribed === ''
            ? null
            : filter_var($rawDeliveryStatusSubscribed, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $callbackUrl = (string) ($this->option('url') ?: url('/api/webhooks/whatsapp/templates-status'));
        $callbackHost = strtolower((string) parse_url($callbackUrl, PHP_URL_HOST));
        $callbackIsLocalhost = in_array($callbackHost, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true);

        $deliveryStatusResult = match ($deliveryStatusSubscribed) {
            true => 'SUBSCRIBED',
            false => 'NOT SUBSCRIBED',
            null => 'NOT RECORDED',
        };

        $deliveryStatusMeaning = match ($deliveryStatusSubscribed) {
            true => 'The messages field is subscribed; delivery callbacks can arrive.',
            false => 'Subscribe to the messages field in the Meta App Dashboard; delivery callbacks will not arrive otherwise. Also subscribe to message_template_status_update for templates.',
            null => 'It is not recorded whether the messages field is subscribed; confirm in the Meta App Dashboard and set META_WEBHOOK_DELIVERY_STATUS_SUBSCRIBED after subscribing.',
        };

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
                'CALLBACK REACHABILITY',
                $callbackIsLocalhost ? 'LOCALHOST (NOT PUBLIC)' : 'PUBLIC (NOT CHECKED)',
                $callbackIsLocalhost
                    ? 'Meta cannot deliver webhooks to localhost; use a public HTTPS callback URL or a tunnel.'
                    : 'Set this public URL in Meta App Dashboard -> WhatsApp -> Configuration.',
            ],
            [
                'DELIVERY STATUS FIELD',
                $deliveryStatusResult,
                $deliveryStatusMeaning,
            ],
        ]);

        if ($callbackIsLocalhost) {
            $this->warn('Callback URL is localhost; Meta cannot deliver webhooks to localhost. Configure a public HTTPS URL or a tunnel.');
        }

        if ($deliveryStatusSubscribed === true) {
            $this->info('Delivery status field (messages) is subscribed.');
        } elseif ($deliveryStatusSubscribed === false) {
            $this->warn('Delivery status field (messages) is not subscribed; subscribe to the messages field in the Meta App Dashboard.');
        } else {
            $this->warn('Delivery status field (messages) subscription is not recorded; confirm in the Meta App Dashboard and set META_WEBHOOK_DELIVERY_STATUS_SUBSCRIBED.');
        }

        $configHealthy = $appSecret !== ''
            && $verifyToken !== ''
            && $deliveryStatusSubscribed === true
            && ! $callbackIsLocalhost;

        if ($this->option('meta')) {
            $this->reportMetaDiagnostics();
        }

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

    private function reportMetaDiagnostics(): void
    {
        $gymOption = $this->option('gym');
        $gymId = $gymOption !== null ? filter_var($gymOption, FILTER_VALIDATE_INT) : null;

        $rows = resolve(MetaWebhookDiagnostics::class)->describe(is_int($gymId) ? $gymId : null);

        $this->table(['Meta check', 'Result', 'Details'], array_map(
            static fn (array $row): array => [
                'Meta check' => $row[0],
                'Result' => $row[1],
                'Details' => $row[2],
            ],
            $rows,
        ));
    }
}
