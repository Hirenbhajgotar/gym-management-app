<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources;

use App\Biometrics\Services\ManualAttendancePunchService;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances as ClustersAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Widgets\StaffAttendanceStats;
use App\Filament\BaseResources\BaseResource;
use App\Models\StaffAttendanceSummary;
use App\Models\User;
use App\Services\ReportCacheService;
use App\Services\StaffAttendanceService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

class StaffAttendanceResource extends BaseResource
{
    protected static ?string $model = StaffAttendanceSummary::class;

    protected static ?string $cluster = ClustersAttendances::class;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    /**
     * Staff identities are gym users, not gym-owned rows; the many-to-many
     * relation is the tenant ownership seam for this projected model.
     */
    protected static ?string $tenantOwnershipRelationshipName = 'gyms';

    public static function getLabel(): string
    {
        return 'Staff Attendance';
    }

    public static function getPluralLabel(): string
    {
        return 'Staff Attendances';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->can('view_any_staff_attendance')
            || $user->can('view_staff_attendance')
            || $user->hasAnyRole([
                DefaultRole::SUPER_ADMIN->value,
                DefaultRole::ADMIN->value,
                DefaultRole::GYM_OWNER->value,
            ]);
    }

    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => [
                'view', 'view_any', 'create', 'update', 'delete', 'delete_any',
                'restore', 'restore_any', 'force_delete', 'force_delete_any', 'export',
            ],
            // Receptionists may record punches but must not edit attendance history.
            DefaultRole::RECEPTIONIST->value => ['view', 'view_any', 'create'],
            // Trainers can view their own figures, never their colleagues'.
            DefaultRole::TRAINER->value => ['view'],
        ];
    }

    /**
     * @return Builder<StaffAttendanceSummary>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        $gym = Filament::getTenant();

        if ($gym === null) {
            return $query->whereRaw('1 = 0');
        }

        return resolve(StaffAttendanceService::class)->scopeSummaryQuery(
            $query,
            $gym,
            static::selfScopedViewerId()
        );
    }

    /**
     * @return array{today: int, week: int, month: int, all: int}
     */
    public static function getCachedTabCounts(): array
    {
        $gymId = (int) Filament::getTenant()?->id;
        $viewerId = static::selfScopedViewerId();

        $counts = fn (): array => [
            'today' => static::sessionCount($gymId, [Date::today(), Date::today()], $viewerId),
            'week' => static::sessionCount($gymId, [Date::now()->startOfWeek(), Date::now()->endOfWeek()], $viewerId),
            'month' => static::sessionCount($gymId, [Date::now()->startOfMonth(), Date::now()->endOfMonth()], $viewerId),
            'all' => static::sessionCount($gymId, null, $viewerId),
        ];

        // A trainer's tab badges must not be served from the gym-wide cache.
        if ($viewerId !== null) {
            return $counts();
        }

        return Cache::flexible(
            ReportCacheService::getAttendanceTabCountsCacheKey($gymId, \App\Models\User::class),
            ReportCacheService::getAttendanceStatsCacheTtl(),
            $counts
        );
    }

    public static function table(Table $table): Table
    {
        /** @var \App\Models\Gym $gym */
        $gym = Filament::getTenant();
        $staff = resolve(StaffAttendanceService::class)->staffUsers($gym);

        $viewerId = static::selfScopedViewerId();
        if ($viewerId !== null) {
            $staff = $staff->where('id', $viewerId);
        }

        return $table
            ->defaultSort('users.name')
            ->columns([
                TextColumn::make('name')
                    ->label('Staff member')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('staff_role')
                    ->label('Role')
                    ->badge(),
                TextColumn::make('days_present')
                    ->label('Days present')
                    ->sortable(),
                TextColumn::make('worked_hours')
                    ->label('Total worked hours')
                    ->sortable()
                    ->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 2)),
                TextColumn::make('average_hours_per_session')
                    ->label('Average hours per session')
                    ->sortable()
                    ->formatStateUsing(fn (mixed $state): string => number_format((float) $state, 2)),
                TextColumn::make('session_count')
                    ->label('Session count')
                    ->sortable(),
                TextColumn::make('break_count')
                    ->label('Break count')
                    ->sortable(),
            ])
            ->actions([
                Action::make('record_check_in')
                    ->label('Check in')
                    ->color('success')
                    ->icon('heroicon-o-arrow-right-on-rectangle')
                    ->form([static::punchTimeFormComponent()])
                    ->action(fn (StaffAttendanceSummary $record, array $data) => static::manualPunch(
                        $record,
                        'in',
                        $data['punch_time'] ?? null
                    ))
                    ->visible(fn (): bool => static::canRecordPunches()),

                Action::make('record_break')
                    ->label('Record break')
                    ->color('warning')
                    ->icon('heroicon-o-pause')
                    ->form([static::punchTimeFormComponent()])
                    ->action(fn (StaffAttendanceSummary $record, array $data) => static::manualPunch(
                        $record,
                        'break',
                        $data['punch_time'] ?? null
                    ))
                    ->visible(fn (): bool => static::canRecordPunches()),

                Action::make('record_check_out')
                    ->label('Check out')
                    ->color('info')
                    ->icon('heroicon-o-arrow-left-on-rectangle')
                    ->form([static::punchTimeFormComponent()])
                    ->action(fn (StaffAttendanceSummary $record, array $data) => static::manualPunch(
                        $record,
                        'out',
                        $data['punch_time'] ?? null
                    ))
                    ->visible(fn (): bool => static::canRecordPunches()),
            ])
            ->filters([
                SelectFilter::make('staff_member')
                    ->label('Staff member')
                    ->attribute('users.id')
                    ->options($staff->mapWithKeys(
                        fn ($user): array => [$user->id => $user->name]
                    )->all())
                    ->searchable()
                    ->preload(),
                SelectFilter::make('role')
                    ->label('Role')
                    ->attribute('gym_user.role')
                    ->options([
                        DefaultRole::MANAGER->value => DefaultRole::MANAGER->getLabel(),
                        DefaultRole::RECEPTIONIST->value => DefaultRole::RECEPTIONIST->getLabel(),
                        DefaultRole::TRAINER->value => DefaultRole::TRAINER->getLabel(),
                    ]),
                Filter::make('date_from')
                    ->label('From date')
                    ->form([DatePicker::make('date')->native(false)])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['date'] ?? null)) {
                            return $query;
                        }

                        return $query->whereRaw(
                            'COALESCE(attendances.session_date, DATE(attendances.check_in_time)) >= ?',
                            [(string) $data['date']]
                        );
                    }),
                Filter::make('date_to')
                    ->label('To date')
                    ->form([DatePicker::make('date')->native(false)])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['date'] ?? null)) {
                            return $query;
                        }

                        return $query->whereRaw(
                            'COALESCE(attendances.session_date, DATE(attendances.check_in_time)) <= ?',
                            [(string) $data['date']]
                        );
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaffAttendances::route('/'),
        ];
    }

    public static function getWidgets(): array
    {
        return [
            StaffAttendanceStats::class,
        ];
    }

    private static function selfScopedViewerId(): ?int
    {
        $viewer = auth()->user();

        if ($viewer === null || $viewer->can('view_any_staff_attendance')) {
            return null;
        }

        return (int) $viewer->id;
    }

    /**
     * @param  array{0: \Carbon\CarbonInterface, 1: \Carbon\CarbonInterface}|null  $between
     */
    private static function sessionCount(int $gymId, ?array $between = null, ?int $viewerId = null): int
    {
        $subjects = resolve(StaffAttendanceService::class)->staffSubjectIds(
            Filament::getTenant(),
            $viewerId
        );

        $query = \App\Models\Attendances::query()
            ->where('gym_id', $gymId)
            ->where(function (Builder $query) use ($subjects): void {
                $query->where(function (Builder $query) use ($subjects): void {
                    $query->where('attendanceable_type', \App\Models\User::class)
                        ->whereIn('attendanceable_id', $subjects['user_ids']);
                })->orWhere(function (Builder $query) use ($subjects): void {
                    $query->where('attendanceable_type', \App\Models\Trainer::class)
                        ->whereIn('attendanceable_id', $subjects['trainer_ids']);
                });
            });

        if ($between !== null) {
            $query->whereBetween('created_at', $between);
        }

        return $query->count();
    }

    private static function punchTimeFormComponent(): DateTimePicker
    {
        return DateTimePicker::make('punch_time')
            ->label('Punch time')
            ->native(false)
            ->seconds(false)
            ->default(now())
            ->required();
    }

    private static function canRecordPunches(): bool
    {
        return auth()->user()?->can('create_staff_attendance') === true;
    }

    /**
     * Resolve the projected summary row back to a real User before handing the
     * punch to the shared creator: the session subject type must be User, not
     * the read-only StaffAttendanceSummary projection.
     */
    private static function manualPunch(StaffAttendanceSummary $record, string $direction, mixed $punchTime): void
    {
        $staff = User::query()->findOrFail($record->getKey());
        $gymId = (int) Filament::getTenant()?->id;

        resolve(ManualAttendancePunchService::class)->punch(
            subject: $staff,
            gymId: $gymId,
            direction: $direction,
            punchTime: $punchTime === null ? now() : Carbon::parse((string) $punchTime),
        );
    }
}
