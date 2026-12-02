<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TrainerIdentityService;
use Illuminate\Console\Command;

class BackfillTrainerUserIdentitiesCommand extends Command
{
    protected $signature = 'identity:backfill-trainer-users
        {--gym-id= : Scope the backfill to one gym ID}
        {--dry-run : Report identities without writing any changes}';

    protected $description = 'Link trainer roster rows to trainer-role users and create missing identities';

    public function handle(TrainerIdentityService $service): int
    {
        $gymId = $this->positiveGymId();

        if ($gymId === false) {
            $this->error('--gym-id must be a positive integer.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $stats = $service->backfill($gymId, $dryRun);
        $suffix = $dryRun ? ' (dry run)' : '';

        $this->info(sprintf(
            'Trainer identity backfill completed%s. %d linked to existing users, %d existing users reused, %d users created, %d roles assigned, %d skipped (no email), %d already linked.',
            $suffix,
            $stats['linked_existing'],
            $stats['reused_existing'],
            $stats['users_created'],
            $stats['roles_assigned'],
            $stats['skipped_no_email'],
            $stats['already_linked']
        ));

        return self::SUCCESS;
    }

    private function positiveGymId(): int|false|null
    {
        $raw = $this->option('gym-id');

        if ($raw === null || $raw === '') {
            return null;
        }

        if (! is_numeric($raw) || (int) $raw <= 0 || (string) (int) $raw !== (string) $raw) {
            return false;
        }

        return (int) $raw;
    }
}
