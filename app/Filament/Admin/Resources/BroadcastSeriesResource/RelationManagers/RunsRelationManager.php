<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BroadcastSeriesResource\RelationManagers;

use App\Enums\WhatsAppBroadcastStatusEnum;
use App\Models\WhatsAppBroadcast;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only audit trail of the broadcast rows generated for a series.
 */
class RunsRelationManager extends RelationManager
{
    protected static string $relationship = 'broadcasts';

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Run history is gated by the parent series permission rather than by a
     * separate policy on WhatsAppBroadcast: the parent is the authorized
     * surface, and this relation manager is read-only on a View page.
     */
    protected function can(string $action, ?Model $record = null): bool
    {
        return auth()->user()?->can('view_broadcast_series') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('scheduled_at')
                    ->label('Scheduled')
                    ->dateTime('M d, Y h:i A')
                    ->sortable(),

                TextColumn::make('status')
                    ->badge()
                    ->sortable()
                    ->color(fn (WhatsAppBroadcast $record): string => match ($record->status) {
                        WhatsAppBroadcastStatusEnum::SCHEDULED => 'info',
                        WhatsAppBroadcastStatusEnum::SENDING => 'primary',
                        WhatsAppBroadcastStatusEnum::COMPLETED => 'success',
                        WhatsAppBroadcastStatusEnum::CANCELLED => 'danger',
                        WhatsAppBroadcastStatusEnum::SKIPPED => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('target_count')
                    ->label('Recipients')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('credits_used')
                    ->label('Credits')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('sent_count')
                    ->label('Sent')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('failed_count')
                    ->label('Failed')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('skip_reason')
                    ->label('Reason')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('scheduled_at', 'desc')
            ->paginated([10, 25, 50]);
    }
}
