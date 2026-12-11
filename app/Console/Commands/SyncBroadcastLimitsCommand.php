<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WhatsAppProviderTypeEnum;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\BroadcastLimitSyncService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Sync each Meta WABA tenant's messaging-limit tier into its authoritative
 * broadcast allowance.
 *
 * Twilio tenants are excluded because Twilio exposes no readable daily cap.
 * A failed request, incomplete credentials or an unrecognised tier leaves the
 * last known allowance untouched and makes the command exit non-zero, so the
 * scheduler surfaces the failure rather than silently zeroing the gate.
 */
class SyncBroadcastLimitsCommand extends Command
{
    protected $signature = 'whatsapp:sync-broadcast-limits';

    protected $description = 'Sync Meta WABA messaging-limit tiers into the per-tenant broadcast allowance.';

    public function handle(BroadcastLimitSyncService $syncService): int
    {
        $accounts = WhatsAppAccount::query()
            ->with('phoneNumber')
            ->where(function (Builder $query): void {
                $query->where('provider_type', WhatsAppProviderTypeEnum::WABA->value)
                    ->orWhereNull('provider_type');
            })
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            $this->info('No Meta WABA accounts to sync.');

            return self::SUCCESS;
        }

        $synced = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($accounts as $account) {
            $result = $syncService->syncAccount($account);

            if (($result['skipped'] ?? false) === true) {
                $skipped++;

                continue;
            }

            if (($result['success'] ?? false) !== true) {
                $failed++;
                $error = $result['error'] ?? 'Unknown error';

                $this->error("Gym #{$account->gym_id}: {$error}");
                Log::warning('Broadcast limit sync failed', [
                    'gym_id' => $account->gym_id,
                    'whatsapp_account_id' => $account->id,
                    'error' => $error,
                ]);

                continue;
            }

            $tier = $result['tier'] ?? 'unknown';
            $outcome = match (true) {
                ($result['untiered'] ?? false) === true => 'provider default (untiered)',
                ($result['unlimited'] ?? false) === true => 'unlimited',
                default => ($result['allowance'] ?? 0) . ' recipients per 24h',
            };

            $synced++;
            $this->info("Gym #{$account->gym_id}: {$tier} -> {$outcome}");
        }

        $this->info("Broadcast limit sync complete: {$synced} synced, {$failed} failed, {$skipped} skipped.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
