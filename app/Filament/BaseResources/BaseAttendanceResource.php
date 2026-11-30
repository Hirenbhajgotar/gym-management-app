<?php

declare(strict_types=1);

namespace App\Filament\BaseResources;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances as ClustersAttendances;
use App\Models\Attendances;
use App\Models\Gym;
use App\Services\AttendanceCorrectionService;
use App\Services\ReportCacheService;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

abstract class BaseAttendanceResource extends BaseResource
{
    protected static ?string $model = Attendances::class;

    protected static ?string $cluster = ClustersAttendances::class;

    /**
     * Attendance resources have custom permissions - all roles can view, managers can manage.
     */
    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => [
                'view',
                'view_any',
                'create',
                'update',
                'delete',
                'restore',
                'delete_any',
                'restore_any',
                'force_delete',
                'force_delete_any',
                'export',
                'import',
                'reorder',
                'replicate',
                'approve',
            ],
            // Receptionists may record punches but must never edit history.
            DefaultRole::RECEPTIONIST->value => ['view', 'view_any', 'create', 'export'],
            // Trainers may view attendance but never edit it.
            DefaultRole::TRAINER->value => ['view', 'view_any', 'create', 'export'],
        ];
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check();
    }

    /**
     * @return Builder<\App\Models\Attendances>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('attendanceable_type', static::getAttendanceableType());
    }

    /**
     * @return array{today: int, week: int, month: int, all: int}
     */
    public static function getCachedTabCounts(): array
    {
        $gymId = (int) Filament::getTenant()?->id;

        return Cache::flexible(
            ReportCacheService::getAttendanceTabCountsCacheKey($gymId, static::getAttendanceableType()),
            ReportCacheService::getAttendanceStatsCacheTtl(),
            fn (): array => [
                'today' => static::getEloquentQuery()->where('gym_id', $gymId)->whereDate('created_at', Date::today())->count(),
                'week' => static::getEloquentQuery()->where('gym_id', $gymId)->whereBetween('created_at', [Date::now()->startOfWeek(), Date::now()->endOfWeek()])->count(),
                'month' => static::getEloquentQuery()->where('gym_id', $gymId)->whereBetween('created_at', [Date::now()->startOfMonth(), Date::now()->endOfMonth()])->count(),
                'all' => static::getEloquentQuery()->where('gym_id', $gymId)->count(),
            ]
        );
    }

    abstract protected static function getAttendanceableType(): string;

    public static function form(Form $form): Form
    {
        return $form->schema([
            ...static::attendanceFormFields(),

            // On the edit page a reason is mandatory: no attendance history may
            // be changed without leaving an explanation behind.
            Textarea::make('reason')
                ->label('Correction reason')
                ->helperText('Required for every correction and permanently recorded in the audit trail.')
                ->required(fn (string $operation): bool => $operation === 'edit')
                ->minLength(3)
                ->maxLength(500)
                ->columnSpanFull()
                ->hiddenOn('create'),
        ]);
    }

    /**
     * @return array<int, mixed>
     */
    public static function attendanceFormFields(): array
    {
        /**
         * @var Gym $currentGym
         */
        $currentGym = Filament::getTenant();
        $attendanceableModel = static::getAttendanceableType();

        $select = Select::make('attendanceable_id')
            ->label(static::getLabelForSelect())
            ->required()
            ->searchable()
            ->options(function () use ($currentGym, $attendanceableModel) {
                $modelClass = $attendanceableModel;

                return $modelClass::where('gym_id', $currentGym->id)->orderBy('name', 'asc')->pluck('name', 'id');
            });

        // Conditionally add createOptionForm if getOptionFormSchema() exists in the child class
        if (method_exists(static::class, 'getOptionFormSchema')) {
            $select
                ->createOptionForm(static::getOptionFormSchema())
                ->createOptionUsing(function (array $data) use ($currentGym) {
                    $data['gym_id'] = $currentGym->id;
                    $modelClass = static::getAttendanceableType();
                    $attendance = $modelClass::create($data);

                    return $attendance->id;
                });
        }

        return [
            Section::make('Attendance Details')
                ->schema([
                    $select,

                    ToggleButtons::make('status')
                        ->inline()
                        ->options(AttendanceStatus::class)
                        ->afterStateUpdated(function (Get $get, Set $set) {
                            if ($get('status') === AttendanceStatus::Absent->value) {
                                $set('check_in_time', null);
                                $set('check_out_time', null);
                            }
                        })
                        ->reactive()
                        ->required(),

                    DateTimePicker::make('check_in_time')
                        ->label('Check-In Time')
                        ->native(false)
                        ->closeOnDateSelection(true)
                        ->required(fn (Get $get) => $get('status') !== AttendanceStatus::Absent->value)
                        ->default(now()),

                    DateTimePicker::make('check_out_time')
                        ->label('Check-Out Time')
                        ->native(false)
                        ->closeOnDateSelection(true)
                        ->nullable(),

                    Textarea::make('note')
                        ->label('Note')
                        ->rows(3)
                        ->nullable()
                        ->columnSpanFull(),
                ])->columns(2),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('attendanceable.name')
                    ->label('Name')
                    ->searchable(),

                TextColumn::make('check_in_time')
                    ->label('Check-In Time')
                    ->badge()
                    ->dateTime(),

                TextColumn::make('check_out_time')
                    ->label('Check-Out Time')
                    ->badge()
                    ->dateTime(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),

                TextColumn::make('duration')
                    ->label('Duration')
                    ->badge()
                    ->color('warning'),

                TextColumn::make('created_at')
                    ->label('Date')
                    ->date('M d, Y')
                    ->sortable(),

                TextColumn::make('check_in_method')
                    ->label('Method')
                    ->badge()
                    ->color(fn (string $state) => $state === 'biometric' ? 'info' : 'gray')
                    ->formatStateUsing(fn (?string $state) => $state === 'biometric' ? 'Biometric' : 'Manual'),

                TextColumn::make('biometricDevice.name')
                    ->label('Device')
                    ->badge()
                    ->color('warning')
                    ->hidden(fn (): bool => ! in_array('device_id', (new Attendances())->getFillable())),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(AttendanceStatus::class),

                SelectFilter::make('attendanceable_id')
                    ->label(static::getLabelForSelect())
                    ->options(function () {
                        /** @var Gym $currentGym */
                        $currentGym = Filament::getTenant();
                        $modelClass = static::getAttendanceableType();

                        return $modelClass::where('gym_id', $currentGym->id)->pluck('name', 'id');
                    })
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                Action::make('checkIn')
                    ->label('Check-In')
                    ->color('success')
                    ->action(function (Attendances $record) {
                        if (! $record->check_in_time) {
                            $record->update([
                                'check_in_time' => now(),
                                'status' => AttendanceStatus::Present,
                            ]);
                        }
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Confirm Check-In')
                    ->modalDescription('Are you sure you want to check in this ' . static::getEntityType() . '?')
                    ->modalSubmitActionLabel('Yes, Check-In')
                    ->visible(fn (Attendances $record) => (! $record->check_in_time && $record->status !== AttendanceStatus::Absent)),

                Action::make('checkOut')
                    ->label('Check-Out')
                    ->color('success')
                    ->action(function (Attendances $record) {
                        if ($record->check_in_time && ! $record->check_out_time) {
                            $record->update([
                                'check_out_time' => now(),
                                'status' => AttendanceStatus::Completed,
                            ]);
                        }
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Confirm Check-Out')
                    ->modalDescription('Are you sure you want to check out this ' . static::getEntityType() . '?')
                    ->modalSubmitActionLabel('Yes, Check-Out')
                    ->visible(fn (Attendances $record) => ($record->check_in_time && ! $record->check_out_time) && $record->status !== AttendanceStatus::Absent),

                Action::make('markAbsent')
                    ->label('Mark Absent')
                    ->color('danger')
                    ->action(function (Attendances $record) {
                        if (! $record->check_in_time && ! $record->check_out_time) {
                            $record->update([
                                'status' => AttendanceStatus::Absent,
                            ]);
                        }
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Mark as Absent')
                    ->modalDescription('Are you sure you want to mark this ' . static::getEntityType() . ' as absent?')
                    ->modalSubmitActionLabel('Yes, Mark Absent')
                    ->visible(fn (Attendances $record) => ! $record->check_in_time && ! $record->check_out_time),
                EditAction::make()
                    ->visible(fn (): bool => static::canEditAttendance())
                    ->authorize(fn (): bool => static::canEditAttendance())
                    ->form([
                        ...static::attendanceFormFields(),
                        Textarea::make('reason')
                            ->label('Correction reason')
                            ->helperText('Required for every correction and permanently recorded in the audit trail.')
                            ->required()
                            ->minLength(3)
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->action(function (Attendances $record, array $data): void {
                        $reason = $data['reason'] ?? null;
                        unset($data['reason']);

                        resolve(AttendanceCorrectionService::class)->correct(
                            $record,
                            [...$data, 'reason' => $reason],
                            auth()->user()
                        );

                        Notification::make()
                            ->title('Attendance corrected')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),

                    BulkAction::make('markAbsent')
                        ->label('Mark as Absent')
                        ->icon('heroicon-o-x-mark')
                        ->color('danger')
                        ->action(function (Collection $records) {
                            $records->each(function (Attendances $record) {
                                if (! $record->check_in_time && ! $record->check_out_time) {
                                    $record->update(['status' => AttendanceStatus::Absent]);
                                }
                            });
                            Notification::make()
                                ->title('Bulk action completed')
                                ->success()
                                ->send();
                        })
                        ->requiresConfirmation(),
                ]),
            ]);
    }

    /**
     * Only managers and owners/administrators may rewrite attendance history.
     * Receptionists and trainers are never shown the edit action, even if a
     * stale permission grant exists on their role.
     */
    public static function canEditAttendance(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if ($user->hasAnyRole([
            DefaultRole::SUPER_ADMIN->value,
            DefaultRole::ADMIN->value,
            DefaultRole::GYM_OWNER->value,
        ])) {
            return true;
        }

        // The attendance resources share the Attendances model, so both the
        // policy permission and the resource-specific permission are accepted.
        foreach (['update_attendance', 'update_' . (new static())->getPermissionSlug()] as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return $user->can('update_gym_member_attendance')
            || $user->can('update_trainer_attendance');
    }

    abstract protected static function getLabelForSelect(): string;

    abstract protected static function getEntityType(): string;
}
