<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DefaultRole;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\GymSetting;
use App\Models\StaffAttendanceSummary;
use App\Models\Trainer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads staff attendance through the staged trainer identity mapping (ADR-0021).
 *
 * A staff member is a user with an active gym-scoped manager, receptionist or
 * trainer role. Owners and administrators are excluded, and a person holding
 * more than one staff role has one history under the primary role in the fixed
 * manager, receptionist, trainer order. Historical trainer rows keep their
 * Trainer subject type and are folded in through the trainer/user link instead
 * of being rewritten.
 */
class StaffAttendanceService
{
    /** The gym setting key holding the minimum completed hours for a present day. */
    public const PRESENT_DAY_MIN_HOURS_KEY = 'staff_present_day_min_hours';

    /** Used whenever a gym has not configured its own threshold. */
    public const DEFAULT_PRESENT_DAY_MIN_HOURS = 4.0;

    /** @var array<int, DefaultRole> */
    private const PRIMARY_ROLE_ORDER = [
        DefaultRole::MANAGER,
        DefaultRole::RECEPTIONIST,
        DefaultRole::TRAINER,
    ];

    /** @return Collection<int, User> keyed by user id */
    public function staffUsers(Gym $gym): Collection
    {
        $staffRoles = array_map(
            fn (DefaultRole $role): string => $role->value,
            self::PRIMARY_ROLE_ORDER
        );

        $users = User::query()
            ->whereHas('gyms', function ($query) use ($gym, $staffRoles): void {
                $query->where('gyms.id', $gym->id)
                    ->where('gym_user.active', true)
                    ->whereIn('gym_user.role', $staffRoles);
            })
            ->with([
                'gyms' => fn ($query) => $query->where('gyms.id', $gym->id),
                'roles',
            ])
            ->get();

        return $users->filter(function (User $user): bool {
            if ($user->hasAnyRole([
                DefaultRole::SUPER_ADMIN->value,
                DefaultRole::ADMIN->value,
                DefaultRole::GYM_OWNER->value,
            ])) {
                return false;
            }

            return $this->primaryRole($user) !== null;
        })->keyBy('id');
    }

    /**
     * Subject keys used by the staff list query: user ids for staff sessions and
     * trainer roster ids for historical sessions mapped back to those users.
     *
     * @return array{user_ids: array<int, int>, trainer_ids: array<int, int>}
     */
    public function staffSubjectIds(Gym $gym, ?int $viewerUserId = null): array
    {
        $staffUsers = $this->staffUsers($gym);

        if ($viewerUserId !== null) {
            $staffUsers = $staffUsers->where('id', $viewerUserId);
        }

        $userIds = $staffUsers->keys()->map(fn (mixed $id): int => (int) $id)->all();

        $trainerIds = Trainer::query()
            ->where('gym_id', $gym->id)
            ->whereNotNull('user_id')
            ->whereIn('user_id', $userIds)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return ['user_ids' => $userIds, 'trainer_ids' => $trainerIds];
    }

    /**
     * Scope a staff-summary query so the table can filter, sort and paginate
     * the same figures as summaries(). Historical trainer rows are joined
     * through the compatibility mapping, never rewritten to a User subject.
     *
     * @param  Builder<StaffAttendanceSummary>  $query
     * @return Builder<StaffAttendanceSummary>
     */
    public function scopeSummaryQuery(Builder $query, Gym $gym, ?int $viewerUserId = null): Builder
    {
        $staffRoles = array_map(
            fn (DefaultRole $role): string => $role->value,
            self::PRIMARY_ROLE_ORDER
        );

        $workedMinutes = 'TIMESTAMPDIFF(MINUTE, attendances.check_in_time, COALESCE(attendances.check_out_time, NOW()))';
        $minimumMinutes = $this->presentDayMinimumHours($gym) * 60;

        // A present day is a calendar date whose *completed* sessions reach the
        // gym's minimum. Aggregate qualifying dates before joining them back so
        // the attendance aggregates below are not multiplied by extra join rows.
        $completedByDate = DB::query()
            ->from('attendances as staff_day_session')
            ->selectRaw(
                'CASE WHEN staff_day_session.attendanceable_type = ? '
                . 'THEN staff_day_session.attendanceable_id ELSE trainer_link.user_id END as staff_user_id, '
                . 'COALESCE(staff_day_session.session_date, DATE(staff_day_session.check_in_time)) as present_date, '
                . 'SUM(TIMESTAMPDIFF(MINUTE, staff_day_session.check_in_time, '
                . 'staff_day_session.check_out_time)) as completed_minutes',
                [User::class]
            )
            ->leftJoin('trainers as trainer_link', function (JoinClause $join) use ($gym): void {
                $join->on('trainer_link.id', '=', 'staff_day_session.attendanceable_id')
                    ->where('trainer_link.gym_id', $gym->id)
                    ->where('staff_day_session.attendanceable_type', Trainer::class);
            })
            ->where('staff_day_session.gym_id', $gym->id)
            ->whereNotNull('staff_day_session.check_in_time')
            ->whereNotNull('staff_day_session.check_out_time')
            ->whereIn('staff_day_session.check_in_result', ['granted', 'suspicious', 'pending_review'])
            ->whereIn('staff_day_session.attendanceable_type', [User::class, Trainer::class])
            ->groupBy('staff_user_id', 'present_date')
            ->havingRaw(
                'SUM(TIMESTAMPDIFF(MINUTE, staff_day_session.check_in_time, '
                . 'staff_day_session.check_out_time)) >= ?',
                [$minimumMinutes]
            );

        $presentDayCounts = DB::query()
            ->fromSub($completedByDate, 'completed_staff_days')
            ->selectRaw('staff_user_id, COUNT(*) as days_present')
            ->groupBy('staff_user_id');

        $query->join('gym_user', 'gym_user.user_id', '=', 'users.id')
            ->where('gym_user.gym_id', $gym->id)
            ->where('gym_user.active', true)
            ->whereIn('gym_user.role', $staffRoles)
            ->leftJoin('trainers', function (JoinClause $join) use ($gym): void {
                $join->on('trainers.user_id', '=', 'users.id')
                    ->where('trainers.gym_id', $gym->id);
            })
            ->leftJoin('attendances', function (JoinClause $join) use ($gym): void {
                $join->whereRaw('attendances.gym_id = ?', [$gym->id])
                    ->whereRaw('attendances.check_in_time IS NOT NULL')
                    ->whereRaw("attendances.check_in_result IN ('granted', 'suspicious', 'pending_review')")
                    ->whereRaw(
                        '((attendances.attendanceable_type = ? AND attendances.attendanceable_id = users.id)'
                        . ' OR (attendances.attendanceable_type = ? AND attendances.attendanceable_id = trainers.id))',
                        [User::class, Trainer::class]
                    );
            })
            ->leftJoinSub($presentDayCounts, 'present_day_counts', function (JoinClause $join): void {
                $join->on('present_day_counts.staff_user_id', '=', 'users.id');
            })
            ->selectRaw(
                'users.*, gym_user.role as staff_role, '
                . 'COUNT(DISTINCT attendances.id) as session_count, '
                . 'ROUND(COALESCE(SUM(' . $workedMinutes . '), 0) / 60, 2) as worked_hours, '
                . 'ROUND(COALESCE(SUM(' . $workedMinutes . '), 0) / 60 '
                . '/ NULLIF(COUNT(DISTINCT attendances.id), 0), 2) as average_hours_per_session, '
                . 'COALESCE(SUM(JSON_LENGTH(COALESCE(attendances.break_punches, JSON_ARRAY()))), 0) as break_count, '
                . 'COALESCE(MAX(present_day_counts.days_present), 0) as days_present'
            )
            ->groupBy('users.id', 'gym_user.role');

        if ($viewerUserId !== null) {
            $query->where('users.id', $viewerUserId);
        }

        return $query;
    }

    /**
     * One row per staff member with worked-hours figures across both subject
     * types. An open session contributes tentative hours for display only and
     * never counts as a present day. A calendar date is present only when its
     * completed sessions reach the gym's configured minimum hours; the setting
     * is read on every call so a changed threshold is reflected immediately.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function summaries(
        Gym $gym,
        ?int $staffUserId = null,
        ?string $role = null,
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?int $viewerUserId = null
    ): Collection {
        $staffUsers = $this->staffUsers($gym);
        $minimumMinutes = $this->presentDayMinimumHours($gym) * 60;

        if ($viewerUserId !== null) {
            $staffUsers = $staffUsers->where('id', $viewerUserId);
        }

        if ($staffUserId !== null) {
            $staffUsers = $staffUsers->where('id', $staffUserId);
        }

        if ($role !== null && $role !== '') {
            $staffUsers = $staffUsers->filter(
                fn (User $user): bool => $this->primaryRole($user)?->value === $role
            );
        }

        /** @var Collection<int, int> $trainerToUser trainer id => user id */
        $trainerToUser = Trainer::query()
            ->where('gym_id', $gym->id)
            ->whereNotNull('user_id')
            ->pluck('user_id', 'id')
            ->map(fn (mixed $id): int => (int) $id);

        $userIds = $staffUsers->keys()->map(fn (mixed $id): int => (int) $id)->all();
        $trainerIds = $trainerToUser->keys()->map(fn (mixed $id): int => (int) $id)->all();

        $sessions = Attendances::query()
            ->where('gym_id', $gym->id)
            ->whereNotNull('check_in_time')
            ->whereIn('check_in_result', ['granted', 'suspicious', 'pending_review'])
            ->where(function ($query) use ($userIds, $trainerIds): void {
                $query->where(function ($query) use ($userIds): void {
                    $query->where('attendanceable_type', User::class)
                        ->whereIn('attendanceable_id', $userIds);
                })->orWhere(function ($query) use ($trainerIds): void {
                    $query->where('attendanceable_type', Trainer::class)
                        ->whereIn('attendanceable_id', $trainerIds);
                });
            })
            ->get()
            ->filter(function (Attendances $attendance) use ($trainerToUser): bool {
                return $this->resolveUserId($attendance, $trainerToUser) !== null;
            });

        if ($from !== null || $to !== null) {
            $sessions = $sessions->filter(function (Attendances $attendance) use ($from, $to): bool {
                $date = $this->sessionDate($attendance);

                return ($from === null || strcmp($date, $from->toDateString()) >= 0)
                    && ($to === null || strcmp($date, $to->toDateString()) <= 0);
            });
        }

        $byUser = $sessions->groupBy(
            fn (Attendances $attendance): int => (int) $this->resolveUserId($attendance, $trainerToUser)
        );

        return $staffUsers->values()->sortBy(
            fn (User $user): array => [
                array_search($this->primaryRole($user), self::PRIMARY_ROLE_ORDER, true),
                strtolower((string) $user->name),
                $user->id,
            ]
        )->map(function (User $user) use ($byUser, $minimumMinutes): array {
            /** @var Collection<int, Attendances> $rows */
            $rows = $byUser->get($user->id, new Collection());

            $workedMinutes = 0.0;
            $completedByDate = [];

            foreach ($rows as $row) {
                $minutes = $this->workedMinutes($row);
                $workedMinutes += $minutes;

                if ($row->check_out_time !== null) {
                    $date = $this->sessionDate($row);
                    $completedByDate[$date] = ($completedByDate[$date] ?? 0) + $minutes;
                }
            }

            $workedHours = round($workedMinutes / 60, 2);
            $sessionCount = $rows->count();
            $daysPresent = collect($completedByDate)
                ->filter(fn (float $minutes): bool => $minutes >= $minimumMinutes)
                ->count();

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $this->primaryRole($user)?->value,
                'days_present' => $daysPresent,
                'worked_hours' => $workedHours,
                'average_hours_per_session' => $sessionCount > 0
                    ? round($workedHours / $sessionCount, 2)
                    : 0.0,
                'session_count' => $sessionCount,
                'break_count' => (int) $rows->sum(
                    fn (Attendances $row): int => count($row->break_punches ?? [])
                ),
            ];
        })->values();
    }

    /**
     * @return array{days_present: int, worked_hours: float, average_hours_per_session: float, session_count: int, break_count: int, staff_count: int}
     */
    public function overview(Gym $gym, ?int $viewerUserId = null): array
    {
        $rows = $this->summaries($gym, viewerUserId: $viewerUserId);

        return [
            'days_present' => (int) $rows->sum('days_present'),
            'worked_hours' => round((float) $rows->sum('worked_hours'), 2),
            'average_hours_per_session' => $rows->sum('session_count') > 0
                ? round(((float) $rows->sum('worked_hours')) / $rows->sum('session_count'), 2)
                : 0.0,
            'session_count' => (int) $rows->sum('session_count'),
            'break_count' => (int) $rows->sum('break_count'),
            'staff_count' => $rows->count(),
        ];
    }

    /**
     * Hours of completed sessions a calendar date must reach to count as a
     * present day. The row is read fresh so changing the setting immediately
     * changes both the PHP summaries and the SQL-backed Filament table.
     */
    public function presentDayMinimumHours(Gym $gym): float
    {
        $setting = GymSetting::query()
            ->where('gym_id', $gym->id)
            ->where('key', self::PRESENT_DAY_MIN_HOURS_KEY)
            ->first();

        if ($setting === null) {
            return self::DEFAULT_PRESENT_DAY_MIN_HOURS;
        }

        return max(0.0, (float) $setting->value);
    }

    private function workedMinutes(Attendances $attendance): float
    {
        if ($attendance->check_in_time === null) {
            return 0;
        }

        return $attendance->check_in_time->diffInMinutes(
            $attendance->check_out_time ?? now()
        );
    }

    private function sessionDate(Attendances $attendance): string
    {
        if ($attendance->session_date !== null) {
            return $attendance->session_date->toDateString();
        }

        return $attendance->check_in_time->toDateString();
    }

    /**
     * @param  Collection<int, int>  $trainerToUser
     */
    private function resolveUserId(Attendances $attendance, Collection $trainerToUser): ?int
    {
        if ($attendance->attendanceable_type === User::class) {
            return (int) $attendance->attendanceable_id;
        }

        if ($attendance->attendanceable_type === Trainer::class) {
            return $trainerToUser->get($attendance->attendanceable_id);
        }

        return null;
    }

    private function primaryRole(User $user): ?DefaultRole
    {
        $roleNames = $user->gyms->first()?->pivot?->role;

        $roles = is_string($roleNames) ? [$roleNames] : [];

        foreach ($user->roles as $role) {
            if (is_string($role->name)) {
                $roles[] = $role->name;
            }
        }

        foreach (self::PRIMARY_ROLE_ORDER as $role) {
            if (in_array($role->value, $roles, true)) {
                return $role;
            }
        }

        return null;
    }
}
