<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Enums\BroadcastAudienceModeEnum;
use App\Enums\BroadcastSeriesCadenceEnum;
use App\Enums\BroadcastSeriesStatusEnum;
use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\BroadcastSeriesResource\Pages\ListBroadcastSeries;
use App\Filament\Admin\Resources\BroadcastSeriesResource\Pages\ViewBroadcastSeries;
use App\Filament\Admin\Resources\BroadcastSeriesResource\RelationManagers\RunsRelationManager;
use App\Filament\BaseResources\BaseResource;
use App\Models\BroadcastSeries;
use App\Models\Gym;
use App\Services\WhatsApp\BroadcastSeriesService;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only administration surface for standing broadcast series.
 *
 * There is deliberately no create or edit page: the composer owns series
 * creation, and an active series' audience and template are immutable. Timing
 * changes are exposed as explicit actions that go through BroadcastSeriesService
 * so the future scheduled runs are rebuilt through the orchestrator.
 */
class BroadcastSeriesResource extends BaseResource
{
    protected static ?string $model = BroadcastSeries::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'WhatsApp';

    protected static ?string $navigationLabel = 'Broadcast Series';

    protected static ?string $modelLabel = 'Series';

    protected static ?string $pluralModelLabel = 'Broadcast Series';

    protected static ?int $navigationSort = 6;

    /**
     * Managers may inspect series; only gym administrators (and elevated
     * roles) receive the update ability that gates lifecycle actions.
     *
     * @return array<string, array<int, string>>
     */
    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => ['view', 'view_any'],
            DefaultRole::RECEPTIONIST->value => [],
            DefaultRole::TRAINER->value => [],
        ];
    }

    /**
     * @return Builder<BroadcastSeries>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $tenantId = static::getTenantKey();

        if ($tenantId !== null) {
            $query->where('gym_id', $tenantId);
        }

        return $query;
    }

    public static function getTenantKey(): ?int
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();

        return $tenant?->id;
    }

    /**
     * Timing-only form shared by the resource's edit-timing actions. Cadence,
     * anchor, clock times and bounds are editable; audience and template fields
     * are intentionally absent.
     *
     * @return array<int, mixed>
     */
    public static function timingSchema(): array
    {
        return [
            Select::make('cadence')
                ->label('Cadence')
                ->options(BroadcastSeries::cadenceOptions())
                ->default(BroadcastSeriesCadenceEnum::DAILY->value)
                ->native(false)
                ->live()
                ->required(),

            Select::make('anchor_weekday')
                ->label('Weekday')
                ->options(BroadcastSeries::weekdayOptions())
                ->default(1)
                ->native(false)
                ->visible(fn (callable $get): bool => $get('cadence') === BroadcastSeriesCadenceEnum::WEEKLY->value)
                ->required(fn (callable $get): bool => $get('cadence') === BroadcastSeriesCadenceEnum::WEEKLY->value),

            Select::make('anchor_month')
                ->label('Month')
                ->options(self::monthOptions())
                ->default(1)
                ->native(false)
                ->live()
                ->visible(fn (callable $get): bool => $get('cadence') === BroadcastSeriesCadenceEnum::YEARLY->value)
                ->required(fn (callable $get): bool => $get('cadence') === BroadcastSeriesCadenceEnum::YEARLY->value),

            Select::make('anchor_day')
                ->label('Day of month')
                ->options(fn (callable $get): array => self::dayOfMonthOptions(
                    (int) ($get('anchor_month') ?? 1),
                ))
                ->default(1)
                ->native(false)
                ->visible(fn (callable $get): bool => in_array($get('cadence'), [
                    BroadcastSeriesCadenceEnum::MONTHLY->value,
                    BroadcastSeriesCadenceEnum::YEARLY->value,
                ], true))
                ->required(fn (callable $get): bool => in_array($get('cadence'), [
                    BroadcastSeriesCadenceEnum::MONTHLY->value,
                    BroadcastSeriesCadenceEnum::YEARLY->value,
                ], true)),

            Repeater::make('clock_times')
                ->label('Send times')
                ->schema([
                    TimePicker::make('time')
                        ->label('Time')
                        ->seconds(false)
                        ->required(),
                ])
                ->minItems(1)
                ->defaultItems(1)
                ->addActionLabel('Add another time')
                ->helperText('Uses the app timezone. Existing scheduled runs are rebuilt for these times.')
                ->columnSpanFull(),

            DatePicker::make('end_date')
                ->label('End date')
                ->native(false)
                ->minDate(today())
                ->helperText('Optional. The series completes after the last run on this date.'),

            TextInput::make('max_runs')
                ->label('Maximum runs')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->helperText('Optional. Leave both bounds empty to keep running until the 500-run safety cap.'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('template_display_name')
                    ->label('Template')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (BroadcastSeries $record): string => $record->audience_mode->getLabel()),

                TextColumn::make('cadence')
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(fn (BroadcastSeriesCadenceEnum $state): string => $state->getLabel()),

                TextColumn::make('clock_times')
                    ->label('Send times')
                    ->formatStateUsing(fn (mixed $state): string => self::formatClockTimes($state))
                    ->toggleable(),

                TextColumn::make('next_run_at')
                    ->label('Next run')
                    ->dateTime('M d, Y h:i A')
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('generated_runs')
                    ->label('Runs generated')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('sent_runs_count')
                    ->label('Sent runs')
                    ->numeric()
                    ->getStateUsing(fn (BroadcastSeries $record): int => $record->sentRunsCount()),

                TextColumn::make('failed_runs_count')
                    ->label('Failed runs')
                    ->numeric()
                    ->getStateUsing(fn (BroadcastSeries $record): int => $record->failedRunsCount()),

                TextColumn::make('skipped_runs_count')
                    ->label('Skipped runs')
                    ->numeric()
                    ->getStateUsing(fn (BroadcastSeries $record): int => $record->skippedRunsCount()),

                TextColumn::make('end_date')
                    ->label('Ends')
                    ->date('M d, Y')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->badge()
                    ->sortable()
                    ->color(fn (BroadcastSeriesStatusEnum $state): string => $state->getColor()),

                TextColumn::make('pause_reason')
                    ->label('Pause reason')
                    ->color('warning')
                    ->wrap()
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        BroadcastSeriesStatusEnum::ACTIVE->value => BroadcastSeriesStatusEnum::ACTIVE->getLabel(),
                        BroadcastSeriesStatusEnum::PAUSED->value => BroadcastSeriesStatusEnum::PAUSED->getLabel(),
                        BroadcastSeriesStatusEnum::CANCELLED->value => BroadcastSeriesStatusEnum::CANCELLED->getLabel(),
                        BroadcastSeriesStatusEnum::COMPLETED->value => BroadcastSeriesStatusEnum::COMPLETED->getLabel(),
                    ]),
                SelectFilter::make('cadence')
                    ->options(BroadcastSeries::cadenceOptions()),
            ])
            ->actions([
                ActionGroup::make([
                    ViewAction::make(),

                    Action::make('pause')
                        ->label('Pause')
                        ->icon('heroicon-o-pause')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Pause this series?')
                        ->modalDescription('Already-created future runs will be cancelled and their credits refunded. The series will not generate new runs until resumed.')
                        ->visible(fn (BroadcastSeries $record): bool => self::canManageSeries()
                            && $record->isActive())
                        ->action(function (BroadcastSeries $record): void {
                            resolve(BroadcastSeriesService::class)->pause($record);
                            Notification::make()->title('Series paused')->success()->send();
                        }),

                    Action::make('resume')
                        ->label('Resume')
                        ->icon('heroicon-o-play')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Resume this series?')
                        ->modalDescription('Future runs are rebuilt from the current date with the existing audience and template.')
                        ->visible(fn (BroadcastSeries $record): bool => self::canManageSeries()
                            && $record->status === BroadcastSeriesStatusEnum::PAUSED)
                        ->action(function (BroadcastSeries $record): void {
                            $resumed = resolve(BroadcastSeriesService::class)->resume($record);
                            self::notifyResumeOutcome($resumed);
                        }),

                    Action::make('editTiming')
                        ->label('Edit timing')
                        ->icon('heroicon-o-clock')
                        ->color('primary')
                        ->visible(fn (BroadcastSeries $record): bool => self::canManageSeries()
                            && in_array($record->status, [
                                BroadcastSeriesStatusEnum::ACTIVE,
                                BroadcastSeriesStatusEnum::PAUSED,
                            ], true))
                        ->fillForm(fn (BroadcastSeries $record): array => self::timingValues($record))
                        ->form(self::timingSchema())
                        ->action(function (BroadcastSeries $record, array $data): void {
                            resolve(BroadcastSeriesService::class)->editTiming($record, $data);
                            Notification::make()->title('Series timing updated')->success()->send();
                        }),

                    Action::make('cancel')
                        ->label('Cancel series')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Cancel this series?')
                        ->modalDescription('The series is stopped permanently and any scheduled runs are cancelled. This cannot be undone.')
                        ->visible(fn (BroadcastSeries $record): bool => self::canManageSeries()
                            && in_array($record->status, [
                                BroadcastSeriesStatusEnum::ACTIVE,
                                BroadcastSeriesStatusEnum::PAUSED,
                            ], true))
                        ->action(function (BroadcastSeries $record): void {
                            resolve(BroadcastSeriesService::class)->cancel($record);
                            Notification::make()->title('Series cancelled')->success()->send();
                        }),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No broadcast series yet')
            ->emptyStateDescription('Create a recurring broadcast from the composer to see it here.');
    }

    public static function getRelations(): array
    {
        return [
            RunsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBroadcastSeries::route('/'),
            'view' => ViewBroadcastSeries::route('/{record}'),
        ];
    }

    public static function canManageSeries(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->hasRole(DefaultRole::SUPER_ADMIN->value)
            || $user->can('update_broadcast_series');
    }

    /**
     * A resume request can leave the series paused when its template is still
     * invalid, and can complete it when the end bound has passed. Report the
     * real outcome instead of always claiming the series is active.
     */
    public static function notifyResumeOutcome(BroadcastSeries $series): void
    {
        if ($series->isActive()) {
            Notification::make()->title('Series resumed')->success()->send();

            return;
        }

        if ($series->isCompleted()) {
            Notification::make()->title('Series completed')->success()->send();

            return;
        }

        Notification::make()
            ->title('Series still paused')
            ->body($series->pause_reason)
            ->warning()
            ->send();
    }

    /**
     * @return array{cadence: string, anchor_weekday: int, anchor_month: int, anchor_day: int, clock_times: array<int, array{time: string}>, end_date: string|null, max_runs: int|null}
     */
    public static function timingValues(BroadcastSeries $record): array
    {
        /** @var array<int, mixed> $clockTimes */
        $clockTimes = $record->clock_times ?? [];
        $times = [];

        foreach ($clockTimes as $time) {
            if (is_string($time)) {
                $times[] = ['time' => $time];
            } elseif (is_array($time) && is_string($time['time'] ?? null)) {
                $times[] = ['time' => $time['time']];
            }
        }

        if ($times === []) {
            $times[] = ['time' => '09:00'];
        }

        $anchor = $record->anchor_date;

        return [
            'cadence' => $record->cadence->value,
            'anchor_weekday' => $anchor?->dayOfWeekIso ?? 1,
            'anchor_month' => $anchor?->month ?? 1,
            'anchor_day' => $anchor?->day ?? 1,
            'clock_times' => $times,
            'end_date' => $record->end_date?->toDateString(),
            'max_runs' => $record->max_runs,
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function monthOptions(): array
    {
        return [
            1 => 'January',
            2 => 'February',
            3 => 'March',
            4 => 'April',
            5 => 'May',
            6 => 'June',
            7 => 'July',
            8 => 'August',
            9 => 'September',
            10 => 'October',
            11 => 'November',
            12 => 'December',
        ];
    }

    /**
     * February offers 29 so a leap-day yearly anchor stays selectable; the
     * service clamps it to February 28 in non-leap years.
     *
     * @return array<int, int>
     */
    private static function dayOfMonthOptions(int $month = 1): array
    {
        $month = max(1, min(12, $month));
        $days = in_array($month, [4, 6, 9, 11], true) ? 30 : ($month === 2 ? 29 : 31);

        return array_combine(range(1, $days), range(1, $days));
    }

    /**
     * Shared formatter for the stored clock-time array, used by both the table
     * and the detail infolist so absent or malformed values read the same way.
     */
    public static function formatClockTimes(mixed $state): string
    {
        if (! is_array($state)) {
            return '—';
        }

        $labels = [];
        foreach ($state as $time) {
            if (is_string($time)) {
                $labels[] = $time;
            }
        }

        return $labels === [] ? '—' : implode(', ', $labels);
    }
}
