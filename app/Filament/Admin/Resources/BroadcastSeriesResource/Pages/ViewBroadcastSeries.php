<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BroadcastSeriesResource\Pages;

use App\Filament\Admin\Resources\BroadcastSeriesResource;
use App\Models\BroadcastSeries;
use App\Services\WhatsApp\BroadcastSeriesService;
use Filament\Actions\Action;
use Filament\Infolists\Components\Grid;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/**
 * Detail view for a standing series. The infolist only reads the stored
 * instruction; audience and template are shown for audit but never editable.
 */
class ViewBroadcastSeries extends ViewRecord
{
    protected static string $resource = BroadcastSeriesResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pause')
                ->label('Pause')
                ->icon('heroicon-o-pause')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => BroadcastSeriesResource::canManageSeries()
                    && $this->record->isActive())
                ->action(function (): void {
                    resolve(BroadcastSeriesService::class)->pause($this->record);
                    $this->record->refresh();
                    Notification::make()->title('Series paused')->success()->send();
                }),

            Action::make('resume')
                ->label('Resume')
                ->icon('heroicon-o-play')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (): bool => BroadcastSeriesResource::canManageSeries()
                    && $this->record->status === BroadcastSeries::STATUS_PAUSED)
                ->action(function (): void {
                    $resumed = resolve(BroadcastSeriesService::class)->resume($this->record);
                    $this->record->refresh();
                    BroadcastSeriesResource::notifyResumeOutcome($resumed);
                }),

            Action::make('editTiming')
                ->label('Edit timing')
                ->icon('heroicon-o-clock')
                ->color('primary')
                ->visible(fn (): bool => BroadcastSeriesResource::canManageSeries()
                    && in_array($this->record->status, [
                        BroadcastSeries::STATUS_ACTIVE,
                        BroadcastSeries::STATUS_PAUSED,
                    ], true))
                ->fillForm(fn (): array => BroadcastSeriesResource::timingValues($this->record))
                ->form(BroadcastSeriesResource::timingSchema())
                ->action(function (array $data): void {
                    resolve(BroadcastSeriesService::class)->editTiming($this->record, $data);
                    $this->record->refresh();
                    Notification::make()->title('Series timing updated')->success()->send();
                }),

            Action::make('cancel')
                ->label('Cancel series')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => BroadcastSeriesResource::canManageSeries()
                    && in_array($this->record->status, [
                        BroadcastSeries::STATUS_ACTIVE,
                        BroadcastSeries::STATUS_PAUSED,
                    ], true))
                ->action(function (): void {
                    resolve(BroadcastSeriesService::class)->cancel($this->record);
                    $this->record->refresh();
                    Notification::make()->title('Series cancelled')->success()->send();
                }),
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make('Template needs attention')
                    ->description('This series is paused. Fix the template problem below, then resume the series.')
                    ->schema([
                        TextEntry::make('pause_reason')
                            ->label('Why the series paused')
                            ->color('warning'),
                    ])
                    ->visible(fn (?BroadcastSeries $record): bool => $record instanceof BroadcastSeries
                        && $record->status === BroadcastSeries::STATUS_PAUSED
                        && filled($record->pause_reason)),

                Section::make('Series')
                    ->description('The stored instruction. Audience and template are fixed for an active series.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('template_display_name')
                                ->label('Template')
                                ->placeholder('—'),
                            TextEntry::make('status')
                                ->badge()
                                ->color(fn (string $state): string => match ($state) {
                                    BroadcastSeries::STATUS_ACTIVE => 'success',
                                    BroadcastSeries::STATUS_PAUSED => 'warning',
                                    BroadcastSeries::STATUS_CANCELLED => 'danger',
                                    default => 'gray',
                                }),
                            TextEntry::make('cadence')
                                ->formatStateUsing(fn (string $state): string => BroadcastSeries::cadenceOptions()[$state] ?? ucfirst($state)),
                            TextEntry::make('clock_times')
                                ->label('Send times')
                                ->formatStateUsing(fn (mixed $state): string => is_array($state) ? implode(', ', array_filter($state, 'is_string')) : '—'),
                            TextEntry::make('audience_mode')
                                ->label('Audience')
                                ->formatStateUsing(fn (string $state): string => $state === BroadcastSeries::AUDIENCE_MODE_MEMBER ? 'Selected members' : 'Audience filter'),
                            TextEntry::make('next_run_at')
                                ->label('Next run')
                                ->dateTime('M d, Y h:i A')
                                ->placeholder('—'),
                            TextEntry::make('generated_runs')
                                ->label('Runs generated')
                                ->numeric(),
                            TextEntry::make('sent_runs_count')
                                ->label('Sent runs')
                                ->numeric()
                                ->getStateUsing(fn (BroadcastSeries $record): int => $record->sentRunsCount()),
                            TextEntry::make('failed_runs_count')
                                ->label('Failed runs')
                                ->numeric()
                                ->getStateUsing(fn (BroadcastSeries $record): int => $record->failedRunsCount()),
                            TextEntry::make('skipped_runs_count')
                                ->label('Skipped runs')
                                ->numeric()
                                ->getStateUsing(fn (BroadcastSeries $record): int => $record->skippedRunsCount()),
                            TextEntry::make('end_date')
                                ->label('End date')
                                ->date('M d, Y')
                                ->placeholder('—'),
                            TextEntry::make('max_runs')
                                ->label('Maximum runs')
                                ->placeholder('—'),
                        ]),
                    ]),
            ]);
    }
}
