<?php

declare(strict_types=1);

namespace App\Actions\WhatsAppAccount;

use App\Models\WhatsAppAccount;
use Filament\Notifications\Notification;

/**
 * Explains and blocks a welcome-credit claim for a gym that bills Meta
 * directly. Shared by the setup wizard action and the purchase-credits page so
 * both surfaces apply the same billing-mode guard and copy.
 */
final class RejectSelfManagedWelcomeCreditsAction
{
    public function __invoke(?WhatsAppAccount $account): bool
    {
        if ($account === null || ! $account->isSelfManaged()) {
            return false;
        }

        Notification::make()
            ->title('Welcome Credits Unavailable')
            ->body('Welcome credits are only available when WhatsApp billing is paid through the app.')
            ->warning()
            ->send();

        return true;
    }
}
