<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\WhatsAppBroadcast;

/**
 * Surfaces a terminal provider rejection on the broadcast run itself.
 *
 * Chunk sending, batch reconciliation, the usage ledger and credit refunds are
 * deliberately untouched: this only stores the exact provider reason once and
 * notifies the right people, so an under-delivered run is no longer silent.
 */
final class BroadcastRunRejectionRecorder
{
    public function __construct(
        private BroadcastRunNotifier $notifier
    ) {}

    public function record(int $broadcastId, int $gymId, string $reason): void
    {
        $updated = WhatsAppBroadcast::query()
            ->whereKey($broadcastId)
            ->where('gym_id', $gymId)
            ->whereNull('skip_reason')
            ->update(['skip_reason' => $reason]);

        if ($updated === 0) {
            return;
        }

        /** @var WhatsAppBroadcast|null $run */
        $run = WhatsAppBroadcast::query()->find($broadcastId);

        if ($run instanceof WhatsAppBroadcast) {
            $this->notifier->notifyRejected($run, $reason);
        }
    }
}
