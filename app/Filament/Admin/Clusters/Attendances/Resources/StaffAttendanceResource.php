<?php

declare(strict_types=1);

namespace App\Filament\Admin\Clusters\Attendances\Resources;

use App\Enums\AttendancePunchStatus;
use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Attendances as ClustersAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Pages\ListStaffAttendances;
use App\Filament\Admin\Clusters\Attendances\Resources\StaffAttendanceResource\Widgets\StaffAttendanceStats;
use App\Filament\BaseResources\BaseResource;
use App\Models\Attendances;
use App\Models\StaffAttendanceSummary;
use App\Models\User;
use App\Services\AttendanceCorrectionService;
use App\Services\Biometrics\ManualAttendancePunchService;
use App\Services\ReportCacheService;
use App\Services\StaffAttendanceService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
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
            || $user->hasAnyRole(DefaultRole::elevatedRoleValues());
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
    public static function getEloquentQuery(?Carbon $from = null, ?Carbon $to = null): Builder
    {
        // Tenant scope is applied inside StaffAttendanceService so a trainer
        // linked through the roster (without a gym_user pivot) is included too.
        $query = StaffAttendanceSummary::query();

        $gym = Filament::getTenant();

        if ($gym === null) {
            return $query->whereRaw('1 = 0');
        }

        return resolve(StaffAttendanceService::class)->scopeSummaryQuery(
            $query,
            $gym,
            static::selfScopedViewerId(),
            $from,
            $to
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
                TextColumn::make('review_count')
                    ->label('Needs review')
                    ->badge()
                    ->color(fn (mixed $state): string => (int) $state > 0 ? 'warning' : 'gray')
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
                        AttendancePunchStatus::CheckIn,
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
                        AttendancePunchStatus::BreakOut,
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
                        AttendancePunchStatus::CheckOut,
                        $data['punch_time'] ?? null
                    ))
                    ->visible(fn (): bool => static::canRecordPunches()),

                Action::make('correct_session')
                    ->label('Correct times')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->visible(fn (): bool => static::canCorrectAttendance())
                    ->form([
                        Select::make('session_id')
                            ->label('Attendance session')
                            ->required()
                            ->searchable()
                            ->options(fn (StaffAttendanceSummary $record): array => static::sessionOptions($record))
                            ->reactive()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $session = $state === null ? null : Attendances::query()->find($state);

                                $set('check_in_time', $session?->check_in_time?->format('Y-m-d H:i:s'));
                                $set('check_out_time', $session?->check_out_time?->format('Y-m-d H:i:s'));
                            }),
                        DateTimePicker::make('check_in_time')
                            ->label('Check-In Time')
                            ->native(false)
                            ->seconds(false)
                            ->required(),
                        DateTimePicker::make('check_out_time')
                            ->label('Check-Out Time')
                            ->native(false)
                            ->seconds(false)
                            ->nullable()
                            ->after('check_in_time'),
                        Textarea::make('reason')
                            ->label('Correction reason')
                            ->helperText('Required for every correction and permanently recorded in the audit trail.')
                            ->required()
                            ->minLength(3)
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->action(function (StaffAttendanceSummary $record, array $data): void {
                        $session = Attendances::query()->findOrFail($data['session_id']);

                        resolve(AttendanceCorrectionService::class)->correct($session, [
                            'check_in_time' => $data['check_in_time'] ?? null,
                            'check_out_time' => $data['check_out_time'] ?? null,
                            'reason' => $data['reason'],
                        ], auth()->user());

                        Notification::make()
                            ->title('Attendance corrected')
                            ->success()
                            ->send();
                    }),

                Action::make('mark_reviewed')
                    ->label('Mark reviewed')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => static::canCorrectAttendance())
                    ->action(function (StaffAttendanceSummary $record): void {
                        $gym = Filament::getTenant();

                        Attendances::query()
                            ->where('gym_id', $gym?->id)
                            ->where('attendanceable_type', User::class)
                            ->where('attendanceable_id', $record->getKey())
                            ->where('needs_review', true)
                            ->get()
                            ->each(function (Attendances $session): void {
                                $session->update([
                                    'needs_review' => false,
                                    'note' => ($session->note ? $session->note . "\n" : '')
                                        . 'Reviewed by ' . (string) auth()->user()?->name,
                                ]);
                            });

                        Notification::make()
                            ->title('Sessions marked reviewed')
                            ->success()
                            ->send();
                    }),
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
                    ->options(collect(DefaultRole::staffRoles())->mapWithKeys(
                        fn (DefaultRole $role): array => [$role->value => $role->getLabel()]
                    )->all()),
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
                TernaryFilter::make('needs_review')
                    ->label('Needs review')
                    ->placeholder('All sessions')
                    ->trueLabel('Needs review')
                    ->falseLabel('Reviewed')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('attendances.needs_review', true),
                        false: fn (Builder $query): Builder => $query->where('attendances.needs_review', false),
                    ),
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

    public static function selfScopedViewerId(): ?int
    {
        /** @var \App\Models\User|null $viewer */
        $viewer = auth()->user();

        if ($viewer === null
            || $viewer->can('view_any_staff_attendance')
            || $viewer->hasAnyRole(DefaultRole::elevatedRoleValues())) {
            return null;
        }

        return $viewer->id;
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
            ->where('attendanceable_type', \App\Models\User::class)
            ->whereIn('attendanceable_id', $subjects);

        if ($between !== null) {
            $query->whereRaw(
                StaffAttendanceService::sessionDateSql('attendances') . ' BETWEEN ? AND ?',
                [$between[0]->toDateString(), $between[1]->toDateString()]
            );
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
     * Only managers (and owners/administrators) may rewrite attendance history.
     * Receptionists can record punches but cannot correct them, and trainers
     * have no correction permission at all.
     */
    private static function canCorrectAttendance(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if ($user->hasAnyRole(DefaultRole::elevatedRoleValues())) {
            return true;
        }

        return $user->can('update_staff_attendance');
    }

    /**
     * Sessions of this staff identity. Historical trainer sessions were folded
     * onto the linked user by the #392 contract migration.
     *
     * @return array<int|string, string>
     */
    private static function sessionOptions(StaffAttendanceSummary $record): array
    {
        $gym = Filament::getTenant();

        if ($gym === null) {
            return [];
        }

        return Attendances::query()
            ->where('gym_id', $gym->id)
            ->where('attendanceable_type', User::class)
            ->where('attendanceable_id', $record->getKey())
            ->orderByDesc('check_in_time')
            ->get()
            ->mapWithKeys(fn (Attendances $session): array => [
                $session->id => ($session->check_in_time?->format('M d, Y H:i') ?? 'Unknown check-in')
                    . ' → '
                    . ($session->check_out_time?->format('H:i') ?? 'open'),
            ])
            ->all();
    }

    /**
     * Resolve the projected summary row back to a real User before handing the
     * punch to the shared creator: the session subject type must be User, not
     * the read-only StaffAttendanceSummary projection.
     */
    private static function manualPunch(StaffAttendanceSummary $record, AttendancePunchStatus $status, mixed $punchTime): void
    {
        $staff = User::query()->findOrFail($record->getKey());
        $gymId = (int) Filament::getTenant()?->id;

        resolve(ManualAttendancePunchService::class)->punch(
            subject: $staff,
            gymId: $gymId,
            status: $status,
            punchTime: $punchTime === null ? now() : Carbon::parse((string) $punchTime),
        );
    }
}
