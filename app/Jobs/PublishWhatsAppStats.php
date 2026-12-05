<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\WhatsApp\WhatsAppStatsUpdated;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publishes the WhatsApp statistics update for one gym.
 *
 * The job is unique while queued and delayed by a short coalescing window, so
 * a burst of chunk writes or delivery callbacks for the same gym produces one
 * broadcast instead of one per message. Uniqueness is scoped by gym id: two
 * tenants writing at the same time each receive their own broadcast.
 */
final class PublishWhatsAppStats implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying a failed broadcast.
     */
    public int $backoff = 5;

    /**
     * The number of seconds the unique lock is held.
     */
    public int $uniqueFor = 10;

    public function __construct(
        public int $gymId,
    ) {}

    /**
     * The unique identifier for the job.
     */
    public function uniqueId(): string
    {
        return (string) $this->gymId;
    }

    /**
     * Broadcast the statistics update for this gym.
     */
    public function handle(): void
    {
        broadcast(new WhatsAppStatsUpdated($this->gymId));
    }

    /**
     * Handle a job failure.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('PublishWhatsAppStats: broadcast failed', [
            'gym_id' => $this->gymId,
            'exception' => $exception::class,
        ]);
    }
}
