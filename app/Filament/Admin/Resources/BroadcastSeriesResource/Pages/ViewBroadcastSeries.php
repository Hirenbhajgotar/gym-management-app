<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BroadcastSeriesResource\Pages;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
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
                    && $this->record->status === BroadcastSeriesStatusEnum::PAUSED)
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
                        BroadcastSeriesStatusEnum::ACTIVE,
                        BroadcastSeriesStatusEnum::PAUSED,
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
                        BroadcastSeriesStatusEnum::ACTIVE,
                        BroadcastSeriesStatusEnum::PAUSED,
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
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('warning')
                    ->schema([
                        TextEntry::make('pause_reason')
                            ->label('Why the series paused')
                            ->color('warning'),
                    ])
                    ->visible(fn (?BroadcastSeries $record): bool => $record instanceof BroadcastSeries
                        && $record->status === BroadcastSeriesStatusEnum::PAUSED
                        && filled($record->pause_reason)),

                Section::make('Series')
                    ->description('The stored instruction. Audience and template are fixed for an active series.')
                    ->icon('heroicon-o-calendar-days')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('template_display_name')
                                ->label('Template')
                                ->icon('heroicon-o-document-text')
                                ->weight('bold')
                                ->placeholder('—'),
                            TextEntry::make('status')
                                ->badge()
                                ->color(fn (BroadcastSeriesStatusEnum $state): string => $state->getColor()),
                            TextEntry::make('cadence')
                                ->badge()
                                ->formatStateUsing(fn (BroadcastSeriesCadenceEnum $state): string => $state->getLabel()),
                            TextEntry::make('audience_mode')
                                ->label('Audience')
                                ->badge()
                                ->formatStateUsing(fn (BroadcastAudienceModeEnum $state): string => $state->getLabel()),
                            TextEntry::make('clock_times')
                                ->label('Send times')
                                ->icon('heroicon-o-clock')
                                ->formatStateUsing(fn (mixed $state): string => BroadcastSeriesResource::formatClockTimes($state)),
                            TextEntry::make('anchor_date')
                                ->label('Anchor date')
                                ->date('D, M d, Y')
                                ->placeholder('—')
                                ->visible(fn (BroadcastSeries $record): bool => $record->cadence !== BroadcastSeriesCadenceEnum::DAILY),
                        ]),
                    ]),

                Section::make('Schedule & bounds')
                    ->description('When the next run goes out, and what stops the series.')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Grid::make(3)->schema([
                            TextEntry::make('next_run_at')
                                ->label('Next run')
                                ->icon('heroicon-o-calendar')
                                ->dateTime('M d, Y h:i A')
                                ->placeholder('—'),
                            TextEntry::make('end_date')
                                ->label('End date')
                                ->date('M d, Y')
                                ->placeholder('—'),
                            TextEntry::make('max_runs')
                                ->label('Maximum runs')
                                ->placeholder('—'),
                        ]),
                    ]),

                Section::make('Run outcomes')
                    ->description('Generation totals and delivery results across this series.')
                    ->icon('heroicon-o-chart-bar')
                    ->schema([
                        Grid::make(4)->schema([
                            TextEntry::make('generated_runs')
                                ->label('Runs generated')
                                ->numeric(),
                            TextEntry::make('sent_runs_count')
                                ->label('Sent runs')
                                ->numeric()
                                ->icon('heroicon-o-check-circle')
                                ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray')
                                ->getStateUsing(fn (BroadcastSeries $record): int => $record->sentRunsCount()),
                            TextEntry::make('failed_runs_count')
                                ->label('Failed runs')
                                ->numeric()
                                ->icon('heroicon-o-x-circle')
                                ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                                ->getStateUsing(fn (BroadcastSeries $record): int => $record->failedRunsCount()),
                            TextEntry::make('skipped_runs_count')
                                ->label('Skipped runs')
                                ->numeric()
                                ->icon('heroicon-o-forward')
                                ->getStateUsing(fn (BroadcastSeries $record): int => $record->skippedRunsCount()),
                        ]),
                    ]),
            ]);
    }
}
