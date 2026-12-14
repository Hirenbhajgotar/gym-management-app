<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\WhatsApp\BroadcastSeriesService;
use Illuminate\Console\Command;

/**
 * Generate broadcast runs for due series.
 *
 * The command is intentionally lightweight: it reads only the durable
 * next-run timestamp and never enumerates audiences for series that are not
 * due. A chosen slot may therefore run up to five minutes late without adding
 * load, and a missed pass is recovered on the next invocation because the
 * recurrence state lives in the database rather than a delayed queue job.
 */
class GenerateBroadcastSeriesRunsCommand extends Command
{
    protected $signature = 'whatsapp:generate-series-runs
                            {--limit=50 : Maximum number of due series to process per run}';

    protected $description = 'Generate scheduled WhatsApp broadcast runs for due broadcast series';

    public function handle(BroadcastSeriesService $seriesService): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $generated = $seriesService->generateDueRuns($limit);

        if ($generated === 0) {
            $this->info('No due broadcast series to generate.');

            return self::SUCCESS;
        }

        $this->info("Generated {$generated} broadcast series run(s).");

        return self::SUCCESS;
    }
}
