<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\DefaultRole;
use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Filament\Admin\Pages\WhatsApp\MessageActivityBroadcast;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages\ListWhatsAppBroadcastActivities;
use App\Filament\Admin\Resources\WhatsAppBroadcastActivityResource\Pages\ViewWhatsAppBroadcastActivity;
use App\Filament\BaseResources\BaseResource;
use App\Models\WhatsAppBroadcast;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Read-only broadcast-level delivery history: one row per WhatsAppBroadcast
 * run, with recipient-level details reached through the dedicated drill-down.
 */
class WhatsAppBroadcastActivityResource extends BaseResource
{
    protected static ?string $model = WhatsAppBroadcast::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static ?string $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Message Activity';

    protected static ?string $modelLabel = 'Broadcast';

    protected static ?string $pluralModelLabel = 'Broadcasts';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 7;

    /**
     * @return array<string, array<int, string>>
     */
    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => ['view', 'view_any'],
            DefaultRole::RECEPTIONIST->value => ['view', 'view_any'],
            DefaultRole::TRAINER->value => [],
        ];
    }

    public function getPermissionSlug(): string
    {
        return 'message_activity';
    }

    /**
     * @return Builder<WhatsAppBroadcast>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with([
                'template' => static fn (BelongsTo $relation): BelongsTo => $relation
                    ->withTrashed()
                    ->select(['id', 'gym_id', 'name', 'display_name', 'body', 'status', 'variable_placeholder', 'deleted_at']),
            ]);
        $tenantId = static::getTenantKey();

        if ($tenantId !== null) {
            $query->where('whatsapp_broadcasts.gym_id', $tenantId);
        }

        return $query;
    }

    public static function getTenantKey(): ?int
    {
        /** @var \App\Models\Gym|null $tenant */
        $tenant = Filament::getTenant();

        return $tenant?->id;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $tenant = Filament::getTenant();

        return $table
            ->striped()
            ->defaultSort(static function (Builder $query, string $direction): Builder {
                $sortDirection = $direction === 'desc' ? 'desc' : 'asc';

                return $query
                    ->orderByRaw("COALESCE(whatsapp_broadcasts.started_at, whatsapp_broadcasts.created_at) {$sortDirection}")
                    ->orderBy('whatsapp_broadcasts.id', $sortDirection);
            }, 'desc')
            ->defaultPaginationPageOption(10)
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('title')
                    ->label('Broadcast run')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->limit(40)
                    ->tooltip(fn (WhatsAppBroadcast $record): ?string => mb_strlen($record->title) > 40 ? $record->title : null)
                    ->description(fn (WhatsAppBroadcast $record): ?string => filled($record->template?->display_name)
                        ? $record->template->display_name
                        : $record->template?->name)
                    ->url(fn (WhatsAppBroadcast $record): ?string => $tenant === null
                        ? null
                        : MessageActivityBroadcast::getUrl(
                            ['broadcast' => $record->getKey()],
                            true,
                            'admin',
                            $tenant,
                        )),

                TextColumn::make('status')
                    ->label('Run status')
                    ->badge()
                    ->color(fn (?WhatsAppBroadcastStatusEnum $state): string => $state?->getColor() ?? 'gray')
                    ->sortable(),

                TextColumn::make('scheduled_at')
                    ->label('Scheduled')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('started_at')
                    ->label('Started')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—')
                    ->sortable(),

                TextColumn::make('completed_at')
                    ->label('Completed')
                    ->dateTime('M d, Y g:i A')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('target_count')
                    ->label('Targeted')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('sent_count')
                    ->label('Sent')
                    ->numeric()
                    ->alignEnd()
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('failed_count')
                    ->label('Failed')
                    ->numeric()
                    ->alignEnd()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                    ->sortable(),

                TextColumn::make('credits_used')
                    ->label('Credits used')
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('skip_reason')
                    ->label('Skip reason')
                    ->placeholder('—')
                    ->limit(40)
                    ->tooltip(fn (WhatsAppBroadcast $record): ?string => $record->skip_reason)
                    ->color(fn (?string $state): string => filled($state) ? 'warning' : 'gray')
                    ->toggleable(),

                TextColumn::make('id')
                    ->label('Details')
                    ->alignEnd()
                    ->formatStateUsing(fn (): string => 'View')
                    ->icon('heroicon-m-chevron-right')
                    ->iconPosition(IconPosition::After)
                    ->color('primary')
                    ->weight('medium')
                    ->url(fn (WhatsAppBroadcast $record): ?string => $tenant === null
                        ? null
                        : static::getUrl('view', ['record' => $record->getKey()], true, 'admin', $tenant)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Run status')
                    ->native(false)
                    ->options(WhatsAppBroadcastStatusEnum::class),

                Filter::make('started_at')
                    ->label('Started date')
                    ->form([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('Until'),
                    ])
                    ->indicateUsing(static function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = Indicator::make('Started from ' . Carbon::parse((string) $data['from'])->toFormattedDateString())
                                ->removeField('from');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = Indicator::make('Started until ' . Carbon::parse((string) $data['until'])->toFormattedDateString())
                                ->removeField('until');
                        }

                        return $indicators;
                    })
                    ->query(static function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['from'] ?? null),
                                static fn (Builder $query): Builder => $query->whereDate(
                                    'whatsapp_broadcasts.started_at',
                                    '>=',
                                    (string) $data['from'],
                                ),
                            )
                            ->when(
                                filled($data['until'] ?? null),
                                static fn (Builder $query): Builder => $query->whereDate(
                                    'whatsapp_broadcasts.started_at',
                                    '<=',
                                    (string) $data['until'],
                                ),
                            );
                    }),
            ])
            ->actions([])
            ->bulkActions([])
            ->emptyStateIcon('heroicon-o-chat-bubble-left-ellipsis')
            ->emptyStateHeading('No broadcast activity yet')
            ->emptyStateDescription('Broadcast runs and their delivery outcomes will appear here.');
    }

    /**
     * @return array<string, \Filament\Resources\Pages\PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListWhatsAppBroadcastActivities::route('/'),
            'view' => ViewWhatsAppBroadcastActivity::route('/{record}'),
        ];
    }
}
