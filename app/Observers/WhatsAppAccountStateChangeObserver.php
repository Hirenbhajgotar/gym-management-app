<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\NotifyWhatsAppAccountStateChanges;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\WhatsAppStateChangeDiff;
use Illuminate\Support\Facades\DB;

/**
 * Dispatches the shared state-change notifier when a persisted WhatsApp account
 * fact materially changes. The diff is read before the model syncs its originals
 * and the dispatch waits for the transaction to commit, so a rolled-back save
 * never notifies and a repeated value never notifies twice.
 */
class WhatsAppAccountStateChangeObserver
{
    public function updated(WhatsAppAccount $whatsAppAccount): void
    {
        $changes = WhatsAppStateChangeDiff::forAccount($whatsAppAccount);

        if ($changes === []) {
            return;
        }

        $gymId = $whatsAppAccount->gym_id;

        DB::afterCommit(static function () use ($gymId, $changes): void {
            NotifyWhatsAppAccountStateChanges::dispatch($gymId, $changes);
        });
    }
}
