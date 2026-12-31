<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages;

use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource;
use App\Models\WhatsAppAccount;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Computed;

/**
 * @property-read ?WhatsAppAccount $whatsappAccount
 */
class ListWhatsAppBroadcastActivities extends ListRecords
{
    protected static string $resource = WhatsAppBroadcastActivityResource::class;

    protected static ?string $title = 'Message Activity';

    protected static string $view = 'filament.tenant.pages.list-whatsapp-broadcast-activities';

    #[Computed]
    public function whatsappAccount(): ?WhatsAppAccount
    {
        $tenant = Filament::getTenant();

        if ($tenant === null) {
            return null;
        }

        return WhatsAppAccount::query()
            ->where('gym_id', (int) $tenant->getKey())
            ->first();
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        $tenant = Filament::getTenant();

        return [
            Action::make('otherSends')
                ->label('Other Sends')
                ->icon('heroicon-o-list-bullet')
                ->url($tenant === null ? null : MessageActivity::getUrl([], true, 'admin', $tenant)),
        ];
    }
}
