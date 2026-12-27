<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages;

use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
use App\Filament\Admin\Pages\WhatsApp\MessageActivityBroadcast;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource;
use App\Models\WhatsAppBroadcast;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

/**
 * Read-only broadcast run details. Recipient-level outcomes live on the
 * dedicated drill-down page reached from this infolist.
 */
class ViewWhatsAppBroadcastActivity extends ViewRecord
{
    protected static string $resource = WhatsAppBroadcastActivityResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        $tenant = Filament::getTenant();

        return [
            Action::make('otherSends')
                ->label('Other sends')
                ->icon('heroicon-o-list-bullet')
                ->url($tenant === null ? null : MessageActivity::getUrl([], true, 'admin', $tenant)),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        $tenant = Filament::getTenant();

        return $infolist
            ->schema([
                Section::make('Broadcast run')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('title')
                                ->label('Broadcast run')
                                ->weight('bold')
                                ->url(fn (WhatsAppBroadcast $record): ?string => $tenant === null
                                    ? null
                                    : MessageActivityBroadcast::getUrl(
                                        ['broadcast' => $record->getKey()],
                                        true,
                                        'admin',
                                        $tenant,
                                    )),

                            TextEntry::make('status')
                                ->label('Run status')
                                ->badge()
                                ->color(fn (?WhatsAppBroadcastStatusEnum $state): string => $state?->getColor() ?? 'gray'),

                            TextEntry::make('scheduled_at')
                                ->label('Scheduled')
                                ->dateTime('M d, Y g:i A')
                                ->placeholder('—'),

                            TextEntry::make('started_at')
                                ->label('Started')
                                ->dateTime('M d, Y g:i A')
                                ->placeholder('—'),

                            TextEntry::make('completed_at')
                                ->label('Completed')
                                ->dateTime('M d, Y g:i A')
                                ->placeholder('—'),

                            TextEntry::make('skip_reason')
                                ->label('Skip reason')
                                ->placeholder('—')
                                ->color('warning'),
                        ]),
                    ]),

                Section::make('Outcome')
                    ->schema([
                        Grid::make(4)->schema([
                            TextEntry::make('target_count')
                                ->label('Targeted')
                                ->numeric(),

                            TextEntry::make('sent_count')
                                ->label('Sent')
                                ->numeric(),

                            TextEntry::make('failed_count')
                                ->label('Failed')
                                ->numeric()
                                ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),

                            TextEntry::make('credits_used')
                                ->label('Credits used')
                                ->numeric(),
                        ]),
                    ]),

                Section::make('Recipients')
                    ->description('Inspect the delivery status of every recipient in this broadcast run.')
                    ->schema([
                        TextEntry::make('recipients')
                            ->label('Recipient list')
                            ->state('View broadcast recipients')
                            ->url(fn (WhatsAppBroadcast $record): ?string => $tenant === null
                                ? null
                                : MessageActivityBroadcast::getUrl(
                                    ['broadcast' => $record->getKey()],
                                    true,
                                    'admin',
                                    $tenant,
                                )),
                    ]),
            ]);
    }
}
