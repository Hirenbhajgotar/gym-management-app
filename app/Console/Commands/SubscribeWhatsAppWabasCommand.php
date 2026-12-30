<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Helpers\WhatsAppSanitizer;
use App\Models\WhatsAppAccount;
use App\Services\Meta\MetaApiClient;
use App\Services\Meta\MetaContext;
use App\Services\Meta\MetaWabaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Opt-in backfill command to subscribe WABA accounts to this Meta app
 * (`POST /{waba_id}/subscribed_apps`) so delivery and read webhooks arrive.
 *
 * Report-only by default; pass `--execute` to subscribe unsubscribed WABAs
 * and record `webhook_subscribed_at`.
 */
final class SubscribeWhatsAppWabasCommand extends Command
{
    protected $signature = 'whatsapp:subscribe-wabas
        {--execute : Subscribe unsubscribed WABAs instead of only reporting}
        {--gym= : Restrict inspection and subscription to one gym id}';

    protected $description = 'Inspect or subscribe Meta WABA accounts to this app for delivery webhooks';

    public function handle(): int
    {
        $execute = $this->option('execute') === true;
        $gymId = $this->parsePositiveIntOption('gym');

        if ($gymId === false) {
            return self::FAILURE;
        }

        $query = WhatsAppAccount::query()
            ->where('provider_type', WhatsAppProviderTypeEnum::WABA->value)
            ->whereNotNull('waba_id')
            ->whereRaw("TRIM(waba_id) <> ''")
            ->orderBy('id');

        if ($gymId !== null) {
            $query->where('gym_id', $gymId);
        }

        $accounts = $query->get();

        $eligible = 0;
        $alreadySubscribed = 0;
        $subscribed = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($accounts as $account) {
            $wabaId = trim((string) $account->waba_id);
            $token = $account->meta_access_token;

            if (! is_string($token) || trim($token) === '') {
                $skipped++;
                Log::warning('WABA webhook subscription skipped: missing access token', [
                    'gym_id' => $account->gym_id,
                    'waba_id' => $this->maskId($wabaId),
                ]);

                continue;
            }

            $eligible++;

            try {
                $context = new MetaContext($account->gym_id);
                $api = new MetaApiClient($context);
                $service = new MetaWabaService($context, $api);

                $check = $service->isWabaSubscribedToApp($wabaId, $token);

                if (! $check['success']) {
                    $failed++;
                    Log::warning('WABA webhook subscription check failed', [
                        'gym_id' => $account->gym_id,
                        'waba_id' => $this->maskId($wabaId),
                        'status' => $check['status'] ?? null,
                        'error' => WhatsAppSanitizer::sanitizeError($check['error'] ?? 'Unknown error'),
                    ]);

                    continue;
                }

                if ($check['subscribed']) {
                    $alreadySubscribed++;

                    if ($execute && $account->webhook_subscribed_at === null) {
                        $account->update(['webhook_subscribed_at' => now()]);
                    }

                    continue;
                }

                if (! $execute) {
                    continue;
                }

                $result = $service->subscribeWabaToApp($wabaId, $token);

                if ($result['success']) {
                    $account->update(['webhook_subscribed_at' => now()]);
                    $subscribed++;
                } else {
                    $failed++;
                }
            } catch (Throwable $e) {
                $failed++;
                Log::warning('WABA webhook subscription failed with exception', [
                    'gym_id' => $account->gym_id,
                    'waba_id' => $this->maskId($wabaId),
                    'error' => WhatsAppSanitizer::sanitizeError($e->getMessage()),
                ]);
            }
        }

        $this->info($execute
            ? 'WhatsApp WABA webhook subscription (execute)'
            : 'WhatsApp WABA webhook subscription (report-only; pass --execute to apply)');
        $this->info("Eligible: {$eligible}");
        $this->info("Already subscribed: {$alreadySubscribed}");
        $this->info("Subscribed: {$subscribed}");
        $this->info("Failed: {$failed}");
        $this->info("Skipped: {$skipped}");

        return self::SUCCESS;
    }

    private function parsePositiveIntOption(string $name): int|null|false
    {
        $value = $this->option($name);

        if ($value === null || $value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value <= 0) {
            $this->error("The --{$name} option must be a positive integer.");

            return false;
        }

        return (int) $value;
    }

    private function maskId(string $id): string
    {
        $digits = preg_replace('/\D/', '', $id) ?? '';

        return strlen($digits) >= 4 ? '***' . substr($digits, -4) : '***';
    }
}
