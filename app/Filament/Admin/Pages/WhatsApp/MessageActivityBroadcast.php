<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\WhatsApp;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastRecipientStatusEnum;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource;
use App\Filament\BasePages\BasePage;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppBroadcastRecipient;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * @property-read ?WhatsAppAccount $whatsappAccount
 */
class MessageActivityBroadcast extends BasePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'message-activity/{broadcast}';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Broadcast recipients';

    protected static string $view = 'filament.tenant.pages.message-activity-broadcast';

    #[Locked]
    public int $broadcastId = 0;

    #[Locked]
    public string $broadcastTitle = '';

    #[Locked]
    public string $backUrl = '';

    /**
     * The drill-down shares the Message Activity resource's read-only view
     * ability instead of introducing a second delivery-history permission.
     *
     * @return array<string, array<int, string>>
     */
    public function defaultRolePermissions(): array
    {
        return [];
    }

    /**
     * Keep permission discovery anchored to the existing Message Activity page
     * slug; route access is authorized against view_message_activity below.
     */
    public function getPagePermissionSlug(): string
    {
        return 'message_activity';
    }

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->hasAnyRole(DefaultRole::elevatedRoleValues())
            || $user->can('view_message_activity');
    }

    public static function getRoutePath(): string
    {
        return '/message-activity/{broadcast}';
    }

    public static function getRelativeRouteName(): string
    {
        return 'message-activity.broadcast';
    }

    public function mount(int|string $broadcast): void
    {
        $tenant = Filament::getTenant();

        if ($tenant === null) {
            abort(404);
        }

        $gymId = (int) $tenant->getKey();

        $record = WhatsAppBroadcast::query()
            ->where('gym_id', $gymId)
            ->whereKey((int) $broadcast)
            ->first();

        if ($record === null) {
            abort(404);
        }

        $this->broadcastId = (int) $record->getKey();
        $this->broadcastTitle = (string) $record->title;
        $this->backUrl = WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $tenant);
    }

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

    public function getTitle(): string
    {
        return $this->broadcastTitle !== ''
            ? 'Broadcast: ' . $this->broadcastTitle
            : 'Broadcast recipients';
    }

    public function getSubheading(): ?string
    {
        return 'Read-only recipient delivery status for this broadcast run.';
    }

    public function table(Table $table): Table
    {
        $gymId = Filament::getTenant() === null ? 0 : (int) Filament::getTenant()->getKey();

        return $table
            ->query($this->recipientQuery($gymId))
            ->defaultSort('id')
            ->defaultPaginationPageOption(10)
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('member_name')
                    ->label('Member')
                    ->searchable(),

                TextColumn::make('phone_number')
                    ->label('Phone')
                    ->copyable()
                    ->searchable(),

                TextColumn::make('status')
                    ->label('Delivery status')
                    ->badge(),

                TextColumn::make('sent_at')
                    ->label('Sent')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—'),

                TextColumn::make('delivered_at')
                    ->label('Delivered')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—'),

                TextColumn::make('failure_reason')
                    ->label('Failure reason')
                    ->placeholder('—')
                    ->limit(50)
                    ->tooltip(fn (WhatsAppBroadcastRecipient $record): ?string => $record->failure_reason)
                    ->color('danger'),

                TextColumn::make('twilio_message_sid')
                    ->label('Provider message ID')
                    ->limit(20)
                    ->tooltip('Copy to clipboard')
                    ->placeholder('—')
                    ->copyable()
                    ->searchable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Delivery status')
                    ->attribute('status')
                    ->options(WhatsAppBroadcastRecipientStatusEnum::class),
            ])
            ->actions([])
            ->bulkActions([])
            ->emptyStateHeading('No recipients for this broadcast run')
            ->emptyStateDescription('Recipients will appear here once the campaign is queued.');
    }

    /**
     * @return Builder<WhatsAppBroadcastRecipient>
     */
    private function recipientQuery(int $gymId): Builder
    {
        return WhatsAppBroadcastRecipient::query()
            ->where('whatsapp_broadcast_recipients.whatsapp_broadcast_id', $this->broadcastId)
            ->whereIn('whatsapp_broadcast_recipients.whatsapp_broadcast_id', WhatsAppBroadcast::tenantScopedIdSubquery($gymId));
    }
}
