<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\WhatsApp\MetaAccountStateIngestion;
use App\ValueObjects\WhatsApp\MetaAccountStateChange;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies validated account and phone-number state changes from a signed Meta
 * webhook. The controller returns a fast 2xx after queueing this work.
 */
class ProcessMetaAccountStateWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public int $timeout = 60;

    /**
     * @param  list<MetaAccountStateChange>  $changes
     */
    public function __construct(
        public array $changes,
    ) {}

    public function handle(MetaAccountStateIngestion $ingestion): void
    {
        $ingestion->applyChanges($this->changes);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('ProcessMetaAccountStateWebhook: job failed', [
            'error' => $exception->getMessage(),
            'exception' => $exception::class,
        ]);
    }
}
