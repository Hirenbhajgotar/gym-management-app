<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\DefaultRole;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use App\Services\StaffAttendanceService;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * The #392 contract: historical trainer attendance is folded onto the unified
 * staff subject, so the unified staff readers no longer need a Trainer alias.
 */
final class TrainerAttendanceContractTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function historical_trainer_attendance_is_remapped_to_the_staff_user_subject(): void
    {
        Date::setTestNow('2026-11-29 12:00:00');

        $gym = Gym::factory()->create();
        $otherGym = Gym::factory()->create();

        $trainerUser = User::factory()->create();
        $trainerUser->gyms()->attach($gym->id, [
            'role' => DefaultRole::TRAINER->value,
            'active' => true,
        ]);
        $trainer = Trainer::factory()->create([
            'gym_id' => $gym->id,
            'user_id' => $trainerUser->id,
        ]);

        $unlinkedTrainer = Trainer::factory()->create([
            'gym_id' => $otherGym->id,
            'user_id' => null,
        ]);

        $legacy = $this->attendance($gym, Trainer::class, $trainer->id);
        $unlinked = $this->attendance($otherGym, Trainer::class, $unlinkedTrainer->id);
        $staffSession = $this->attendance($gym, User::class, $trainerUser->id);

        $this->runContractMigration();

        $this->assertSame(User::class, $legacy->fresh()->attendanceable_type);
        $this->assertSame($trainerUser->id, (int) $legacy->fresh()->attendanceable_id);
        $this->assertSame(Trainer::class, $unlinked->fresh()->attendanceable_type);
        $this->assertSame(User::class, $staffSession->fresh()->attendanceable_type);

        $row = collect(resolve(StaffAttendanceService::class)->summaries($gym))
            ->firstWhere('user_id', $trainerUser->id);

        $this->assertNotNull($row);
        $this->assertSame(2, $row['session_count']);
        $this->assertSame(8.0, $row['worked_hours']);
        $this->assertSame(1, $row['days_present']);
    }

    /**
     * @param  class-string  $subjectType
     */
    private function attendance(Gym $gym, string $subjectType, int $subjectId): Attendances
    {
        return Attendances::query()->create([
            'gym_id' => $gym->id,
            'attendanceable_type' => $subjectType,
            'attendanceable_id' => $subjectId,
            'check_in_time' => Date::parse('2026-11-29 09:00:00'),
            'check_out_time' => Date::parse('2026-11-29 13:00:00'),
            'session_date' => '2026-11-29',
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
        ]);
    }

    private function runContractMigration(): void
    {
        $migration = require database_path(
            'migrations/2026_11_29_100000_remap_historical_trainer_attendance_to_users.php'
        );
        $migration->up();
    }
}
