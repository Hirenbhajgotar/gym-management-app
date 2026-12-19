<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\NotifyWhatsAppAccountStateChanges;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\WhatsAppStateChangeDiff;
use Illuminate\Support\Facades\DB;

/**
 * Phone-number facts (name and quality rating) produce the same shared notifier
 * as account facts. The diff is read before the model syncs its originals and
 * the dispatch waits for the transaction to commit.
 */
class WhatsAppPhoneNumberStateChangeObserver
{
    public function updated(WhatsAppPhoneNumber $phoneNumber): void
    {
        $changes = WhatsAppStateChangeDiff::forPhone($phoneNumber);

        if ($changes === []) {
            return;
        }

        $account = $phoneNumber->account;

        if ($account === null) {
            return;
        }

        $gymId = $account->gym_id;

        DB::afterCommit(static function () use ($gymId, $changes): void {
            NotifyWhatsAppAccountStateChanges::dispatch($gymId, $changes);
        });
    }
}
