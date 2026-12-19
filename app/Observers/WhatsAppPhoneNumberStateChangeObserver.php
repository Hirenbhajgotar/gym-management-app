<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\NotifyWhatsAppAccountStateChanges;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\WhatsAppStateChangeDiff;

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

        NotifyWhatsAppAccountStateChanges::dispatchAfterCommit($account->gym_id, $changes);
    }
}
