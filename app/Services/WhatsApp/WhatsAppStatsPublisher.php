<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Jobs\PublishWhatsAppStats;

/**
 * Requests a realtime WhatsApp statistics broadcast for a gym.
 *
 * Write paths call {@see request()} after committing their usage-log changes.
 * Every request queues the same unique, slightly delayed job, so a burst of
 * writes inside the coalescing window results in at most one broadcast per gym.
 */
final class WhatsAppStatsPublisher
{
    /**
     * The coalescing window in seconds.
     */
    public const COALESCE_SECONDS = 2;

    /**
     * Request a statistics publish for the given gym.
     */
    public function request(int $gymId): void
    {
        PublishWhatsAppStats::dispatch($gymId)
            ->delay(now()->addSeconds(self::COALESCE_SECONDS))
            ->afterCommit();
    }
}
