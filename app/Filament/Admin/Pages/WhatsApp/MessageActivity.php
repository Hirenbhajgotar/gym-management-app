<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\WhatsApp;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppUsageLogStatusEnum;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource;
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
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Livewire\Attributes\Locked;

class MessageActivity extends BasePage implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationIcon = 'heroicon-o-list-bullet';

    protected static ?string $navigationLabel = 'Other Sends';

    protected static ?string $title = 'Other Sends';

    protected static ?string $navigationGroup = 'WhatsApp';

    protected static ?int $navigationSort = 7;

    protected static string $view = 'filament.tenant.pages.message-activity';

    #[Locked]
    public string $backUrl = '';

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

    public function mount(): void
    {
        $tenant = Filament::getTenant();

        $this->backUrl = $tenant === null
            ? ''
            : WhatsAppBroadcastActivityResource::getUrl('index', [], true, 'admin', $tenant);
    }

    public function getSubheading(): ?string
    {
        return 'Read-only log of non-broadcast WhatsApp sends with no matching broadcast recipient.';
    }

    public function table(Table $table): Table
    {
        $gymId = $this->getTenantGymId() ?? 0;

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
                        static function (Builder $nested) use ($search, $gymId): void {
                            $like = "%{$search}%";

                            $nested->where('whatsapp_usage_logs.recipient', 'like', $like)
                                ->orWhereExists(static function (QueryBuilder $memberQuery) use ($like, $gymId): void {
                                    $memberQuery->selectRaw('1')
                                        ->from('gym_members as member_lookup')
                                        ->whereColumn('member_lookup.phone', 'whatsapp_usage_logs.recipient')
                                        ->where('member_lookup.gym_id', $gymId)
                                        ->where(static function (QueryBuilder $searchQuery) use ($like): void {
                                            $searchQuery->where('member_lookup.name', 'like', $like)
                                                ->orWhere('member_lookup.email', 'like', $like);
                                        });
                                });
                        },
                    )),

                TextColumn::make('member_phone')
                    ->label('Phone')
                    ->placeholder('—')
                    ->copyable()
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->where(
                        'whatsapp_usage_logs.recipient',
                        'like',
                        "%{$search}%",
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
                            );
                    }),

                SelectFilter::make('member_id')
                    ->label('Member')
                    ->searchable()
                    ->optionsLimit(25)
                    ->getSearchResultsUsing(static function (string $search) use ($gymId): array {
                        $like = "%{$search}%";

                        return GymMember::query()
                            ->where('gym_id', $gymId)
                            ->where(static function (Builder $query) use ($like): void {
                                $query->where('name', 'like', $like)
                                    ->orWhere('email', 'like', $like)
                                    ->orWhere('phone', 'like', $like);
                            })
                            ->orderBy('name')
                            ->limit(25)
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->getOptionLabelUsing(static function (mixed $value) use ($gymId): ?string {
                        if (blank($value)) {
                            return null;
                        }

                        $name = GymMember::query()
                            ->where('gym_id', $gymId)
                            ->whereKey($value)
                            ->value('name');

                        return is_string($name) ? $name : null;
                    })
                    ->query(static function (Builder $query, array $data) use ($gymId): Builder {
                        $memberId = $data['value'] ?? null;

                        if (blank($memberId)) {
                            return $query;
                        }

                        return $query->whereIn(
                            'whatsapp_usage_logs.recipient',
                            GymMember::query()
                                ->where('gym_id', $gymId)
                                ->whereKey($memberId)
                                ->select('phone'),
                        );
                    }),
            ])
            ->actions([])
            ->bulkActions([])
            ->emptyStateHeading('No other sends yet')
            ->emptyStateDescription('Non-broadcast WhatsApp sends and delivery outcomes will appear here.');
    }

    /**
     * @return Builder<WhatsAppUsageLog>
     */
    private function messageActivityQuery(int $gymId): Builder
    {
        return WhatsAppUsageLog::query()
            ->leftJoin('whatsapp_broadcast_recipients as recipient', function (JoinClause $join) use ($gymId): void {
                $join->on('recipient.twilio_message_sid', '=', 'whatsapp_usage_logs.twilio_message_sid')
                    ->whereIn('recipient.whatsapp_broadcast_id', WhatsAppBroadcast::tenantScopedIdSubquery($gymId));
            })
            ->where('whatsapp_usage_logs.gym_id', $gymId)
            ->whereNull('recipient.id')
            ->select('whatsapp_usage_logs.*')
            ->selectRaw('whatsapp_usage_logs.recipient as member_phone')
            ->addSelect([
                'member_name' => GymMember::query()
                    ->select('name')
                    ->whereColumn('gym_members.phone', 'whatsapp_usage_logs.recipient')
                    ->where('gym_members.gym_id', $gymId)
                    ->limit(1),
            ]);
    }

    private function getTenantGymId(): ?int
    {
        $tenant = Filament::getTenant();

        return $tenant === null ? null : (int) $tenant->getKey();
    }
}
