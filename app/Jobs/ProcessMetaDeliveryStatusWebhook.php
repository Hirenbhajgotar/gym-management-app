<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\WhatsApp\DeliveryStatusIngestion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies a queued Meta WhatsApp delivery-status webhook payload.
 *
 * The controller verifies and accepts the callback quickly; this job performs
 * the normalisation and persistence so a slow database or transient failure
 * never delays the provider's acknowledgement.
 */
class ProcessMetaDeliveryStatusWebhook implements ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying.
     */
    public int $backoff = 30;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 60;

    /**
     * Create a new job instance.
     *
     * @param  array<string, mixed>  $payload  The raw Meta webhook envelope
     */
    public function __construct(
        public array $payload,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(DeliveryStatusIngestion $ingestion): void
    {
        $ingestion->ingestMetaEnvelope($this->payload);
    }

    /**
     * Handle a job failure.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('ProcessMetaDeliveryStatusWebhook: job failed', [
            'error' => $exception->getMessage(),
            'exception' => $exception::class,
        ]);
    }
}
