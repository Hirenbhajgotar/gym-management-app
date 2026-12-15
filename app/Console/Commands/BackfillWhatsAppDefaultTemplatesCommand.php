<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\WhatsAppAccount\ImportDefaultTemplatesAction;
use App\Enums\WhatsAppAccountStatusEnum;
use App\Enums\WhatsAppAccountVerificationStatusEnum;
use App\Models\WhatsAppAccount;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Imports Default templates for gyms whose WhatsApp account is already active
 * and verified before the activation import existed.
 *
 * The command reports what it would import by default and writes only under
 * `--execute`. It applies the same per-gym marker and name-skip rules as the
 * activation import job, so a gym is backfilled at most once and existing or
 * soft-deleted Gym templates are never overwritten.
 */
class BackfillWhatsAppDefaultTemplatesCommand extends Command
{
    protected $signature = 'whatsapp:backfill-default-templates
        {--execute : Import the active Default templates for eligible gyms instead of only reporting them}';

    protected $description = 'Backfill draft Gym templates from active Default templates for active and verified WhatsApp accounts';

    public const CHUNK_SIZE = 500;

    public function handle(): int
    {
        $execute = $this->option('execute') === true;
        $action = resolve(ImportDefaultTemplatesAction::class);

        $eligible = 0;
        $inserted = 0;
        $skipped = 0;

        WhatsAppAccount::query()
            ->where('status', WhatsAppAccountStatusEnum::ACTIVE->value)
            ->where('verification_status', WhatsAppAccountVerificationStatusEnum::VERIFIED->value)
            ->chunkById(self::CHUNK_SIZE, function (Collection $accounts) use (&$eligible, &$inserted, &$skipped, $execute, $action): void {
                foreach ($accounts as $account) {
                    if ($account->hasImportedDefaultTemplates()) {
                        $skipped++;

                        continue;
                    }

                    $eligible++;

                    if (! $execute) {
                        continue;
                    }

                    try {
                        if ($action($account)) {
                            $inserted++;
                        } else {
                            $skipped++;
                        }
                    } catch (Throwable $exception) {
                        $skipped++;
                        Log::error('WhatsApp default-template backfill failed for gym', [
                            'gym_id' => $account->gym_id,
                            'error' => $exception->getMessage(),
                        ]);
                        report($exception);
                    }
                }
            });

        $this->info($execute
            ? 'WhatsApp default-template backfill (execute)'
            : 'WhatsApp default-template backfill (report-only; pass --execute to write)');
        $this->info("Eligible: {$eligible}");
        $this->info("Inserted: {$inserted}");
        $this->info("Skipped: {$skipped}");

        Log::info('WhatsApp default-template backfill completed', [
            'execute' => $execute,
            'eligible' => $eligible,
            'inserted' => $inserted,
            'skipped' => $skipped,
        ]);

        return self::SUCCESS;
    }
}
