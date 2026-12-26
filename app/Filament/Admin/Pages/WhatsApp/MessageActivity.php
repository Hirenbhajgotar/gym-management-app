<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\WhatsApp;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Filament\BasePages\BasePage;
use App\Models\GymMember;
use App\Models\WhatsAppBroadcast;
use App\Models\WhatsAppUsageLog;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class MessageActivity extends BasePage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-list-bullet';

    protected static ?string $navigationLabel = 'Message Activity';

    protected static ?string $title = 'Message Activity';

    protected static ?string $navigationGroup = 'WhatsApp';

    protected static ?int $navigationSort = 7;

    protected static string $view = 'filament.tenant.pages.message-activity';

    /**
     * @return array<string, array<int, string>>
     */
    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::GYM_OWNER->value => ['page'],
            DefaultRole::MANAGER->value => ['page'],
            DefaultRole::RECEPTIONIST->value => ['page'],
            DefaultRole::TRAINER->value => [],
        ];
    }

    public function getSubheading(): ?string
    {
        return 'Read-only ledger of WhatsApp send attempts and delivery outcomes.';
    }

    public function table(Table $table): Table
    {
        $gymId = $this->getTenantGymId() ?? 0;
        $tenant = Filament::getTenant();

        $memberOptions = GymMember::query()
            ->where('gym_id', $gymId)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $broadcastOptions = WhatsAppBroadcast::query()
            ->where('gym_id', $gymId)
            ->orderByDesc('created_at')
            ->pluck('title', 'id')
            ->all();

        return $table
            ->query($this->messageActivityQuery($gymId))
            ->defaultSort('whatsapp_usage_logs.sent_at', 'desc')
            ->defaultPaginationPageOption(10)
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('member_name')
                    ->label('Member')
                    ->placeholder('—')
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->where(
                        static function (Builder $nested) use ($search): void {
                            $nested->where('member.name', 'like', "%{$search}%")
                                ->orWhere('recipient.member_name', 'like', "%{$search}%")
                                ->orWhere('member.email', 'like', "%{$search}%");
                        },
                    )),

                TextColumn::make('member_phone')
                    ->label('Phone')
                    ->placeholder('—')
                    ->copyable()
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->where(
                        static function (Builder $nested) use ($search): void {
                            $nested->where('member.phone', 'like', "%{$search}%")
                                ->orWhere('recipient.phone_number', 'like', "%{$search}%")
                                ->orWhere('whatsapp_usage_logs.recipient', 'like', "%{$search}%");
                        },
                    )),

                TextColumn::make('broadcast_title')
                    ->label('Broadcast run')
                    ->placeholder('—')
                    ->limit(40)
                    ->url(fn (WhatsAppUsageLog $record): ?string => $record->broadcast_id === null
                        ? null
                        : MessageActivityBroadcast::getUrl(
                            ['broadcast' => $record->broadcast_id],
                            true,
                            'admin',
                            $tenant,
                        )),

                TextColumn::make('status')
                    ->label('Delivery status')
                    ->badge(),

                TextColumn::make('sent_at')
                    ->label('Sent')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—')
                    ->sortable(query: static fn (Builder $query, string $direction): Builder => $query->orderBy('whatsapp_usage_logs.sent_at', $direction)),

                TextColumn::make('delivered_at')
                    ->label('Delivered')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—'),

                TextColumn::make('error_message')
                    ->label('Error / failure reason')
                    ->placeholder('—')
                    ->limit(50)
                    ->tooltip(fn (WhatsAppUsageLog $record): ?string => $record->error_message)
                    ->color('danger'),

                TextColumn::make('credits_used')
                    ->label('Credits used')
                    ->numeric()
                    ->placeholder('—'),

                TextColumn::make('twilio_message_sid')
                    ->label('Provider message ID')
                    ->placeholder('—')
                    ->copyable()
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->where(
                        'whatsapp_usage_logs.twilio_message_sid',
                        'like',
                        "%{$search}%",
                    )),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Delivery status')
                    ->attribute('whatsapp_usage_logs.status')
                    ->options(WhatsAppUsageLogStatusEnum::class),

                Filter::make('sent_at')
                    ->label('Sent date')
                    ->form([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('Until'),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['from'] ?? null),
                                static fn (Builder $query): Builder => $query->whereDate(
                                    'whatsapp_usage_logs.sent_at',
                                    '>=',
                                    (string) $data['from'],
                                ),
                            )
                            ->when(
                                filled($data['until'] ?? null),
                                static fn (Builder $query): Builder => $query->whereDate(
                                    'whatsapp_usage_logs.sent_at',
                                    '<=',
                                    (string) $data['until'],
                                ),
                            )
                            ->when(
                                filled($data['to'] ?? null),
                                static fn (Builder $query): Builder => $query->whereDate(
                                    'whatsapp_usage_logs.sent_at',
                                    '<=',
                                    (string) $data['to'],
                                ),
                            );
                    }),

                SelectFilter::make('member_id')
                    ->label('Member')
                    ->attribute('member.id')
                    ->options($memberOptions)
                    ->searchable()
                    ->preload(),

                SelectFilter::make('broadcast_id')
                    ->label('Broadcast run')
                    ->attribute('broadcast.id')
                    ->options($broadcastOptions)
                    ->searchable()
                    ->preload(),
            ])
            ->actions([])
            ->bulkActions([])
            ->emptyStateHeading('No message activity yet')
            ->emptyStateDescription('WhatsApp sends and delivery outcomes will appear here.');
    }

    /**
     * @return Builder<WhatsAppUsageLog>
     */
    private function messageActivityQuery(int $gymId): Builder
    {
        return WhatsAppUsageLog::query()
            ->leftJoin('whatsapp_broadcast_recipients as recipient', function (JoinClause $join) use ($gymId): void {
                $join->on('recipient.twilio_message_sid', '=', 'whatsapp_usage_logs.twilio_message_sid')
                    ->whereIn('recipient.whatsapp_broadcast_id', function ($query) use ($gymId): void {
                        $query->select('id')
                            ->from('whatsapp_broadcasts')
                            ->where('gym_id', $gymId);
                    });
            })
            ->leftJoin('whatsapp_broadcasts as broadcast', function (JoinClause $join) use ($gymId): void {
                $join->on('broadcast.id', '=', 'recipient.whatsapp_broadcast_id')
                    ->where('broadcast.gym_id', '=', $gymId);
            })
            ->leftJoin('gym_members as member', function (JoinClause $join) use ($gymId): void {
                $join->on('member.id', '=', 'recipient.member_id')
                    ->where('member.gym_id', '=', $gymId);
            })
            ->where('whatsapp_usage_logs.gym_id', $gymId)
            ->select('whatsapp_usage_logs.*')
            ->selectRaw('COALESCE(member.name, recipient.member_name) as member_name')
            ->selectRaw('COALESCE(member.phone, recipient.phone_number, whatsapp_usage_logs.recipient) as member_phone')
            ->selectRaw('broadcast.id as broadcast_id')
            ->selectRaw('broadcast.title as broadcast_title');
    }

    private function getTenantGymId(): ?int
    {
        $tenant = Filament::getTenant();

        return $tenant === null ? null : (int) $tenant->getKey();
    }
}
