<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Models\Attendances;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use Database\Seeders\UserRoleAssignmentSeeder;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class TrainerIdentityBackfillTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private function createTrainerRole(Gym $gym): Role
    {
        return Role::query()->create([
            'name' => 'trainer',
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);
    }

    private function giveTrainerRole(User $user, Gym $gym): void
    {
        $role = Role::query()->where('name', 'trainer')
            ->where('gym_id', $gym->id)->first() ?? $this->createTrainerRole($gym);

        $previousTeamId = getPermissionsTeamId();
        try {
            setPermissionsTeamId($gym->id);
            $user->assignRole($role);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        $user->gyms()->syncWithoutDetaching([
            $gym->id => ['role' => 'trainer', 'active' => true],
        ]);
    }

    #[Test]
    public function trainer_roster_accepts_a_nullable_user_link(): void
    {
        $gym = Gym::factory()->create();
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => null]);

        $this->assertNull($trainer->fresh()->user_id);

        $user = User::factory()->create();
        $trainer->update(['user_id' => $user->id]);

        $this->assertSame($user->id, (int) $trainer->fresh()->user_id);
        $this->assertTrue($trainer->fresh()->user->is($user));
    }

    #[Test]
    public function it_matches_an_existing_trainer_to_a_trainer_role_user_by_gym_and_email(): void
    {
        $gym = Gym::factory()->create();
        $user = User::factory()->create(['email' => 'matched.trainer@example.com']);
        $this->giveTrainerRole($user, $gym);

        $trainer = Trainer::factory()->create([
            'gym_id' => $gym->id,
            'email' => 'matched.trainer@example.com',
            'user_id' => null,
        ]);

        $this->artisan('identity:backfill-trainer-users')->assertSuccessful();

        $this->assertSame($user->id, (int) $trainer->fresh()->user_id);
        $this->assertSame(1, User::query()->where('email', 'matched.trainer@example.com')->count());
        $this->assertSame(1, $user->fresh()->gyms()->whereKey($gym->id)->count());
    }

    #[Test]
    public function it_creates_a_trainer_role_user_and_gym_assignment_for_an_unmatched_trainer(): void
    {
        $gym = Gym::factory()->create();
        $trainer = Trainer::factory()->create([
            'gym_id' => $gym->id,
            'email' => 'new.trainer@example.com',
            'user_id' => null,
        ]);
        $usersBefore = User::query()->count();

        $this->artisan('identity:backfill-trainer-users')->assertSuccessful();

        $user = User::query()->where('email', 'new.trainer@example.com')->firstOrFail();
        $this->assertSame($usersBefore + 1, User::query()->count());
        $this->assertSame($trainer->name, $user->name);
        $this->assertSame($user->id, (int) $trainer->fresh()->user_id);

        $previousTeamId = getPermissionsTeamId();
        try {
            setPermissionsTeamId($gym->id);
            $this->assertTrue($user->hasRole('trainer'));
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        $pivot = $user->gyms()->whereKey($gym->id)->firstOrFail()->pivot;
        $this->assertSame('trainer', $pivot->role);
        $this->assertTrue((bool) $pivot->active);
    }

    #[Test]
    public function it_does_not_create_duplicate_identities_when_run_repeatedly(): void
    {
        $gym = Gym::factory()->create();
        $trainer = Trainer::factory()->create([
            'gym_id' => $gym->id,
            'email' => 'repeat.trainer@example.com',
            'user_id' => null,
        ]);

        $this->artisan('identity:backfill-trainer-users')->assertSuccessful();
        $userId = (int) $trainer->fresh()->user_id;

        $this->artisan('identity:backfill-trainer-users')
            ->expectsOutputToContain('1 already linked')
            ->assertSuccessful();

        $this->assertSame(1, User::query()->where('email', 'repeat.trainer@example.com')->count());
        $this->assertSame($userId, (int) $trainer->fresh()->user_id);
        $this->assertSame(1, User::query()->findOrFail($userId)->gyms()->whereKey($gym->id)->count());
    }

    #[Test]
    public function it_keeps_the_backfill_tenant_isolated(): void
    {
        $gymA = Gym::factory()->create();
        $gymB = Gym::factory()->create();
        $userA = User::factory()->create(['email' => 'tenant.a@example.com']);
        $userB = User::factory()->create(['email' => 'tenant.b@example.com']);
        $this->giveTrainerRole($userA, $gymA);
        $this->giveTrainerRole($userB, $gymB);

        $trainerA = Trainer::factory()->create([
            'gym_id' => $gymA->id,
            'email' => 'tenant.a@example.com',
            'user_id' => null,
        ]);
        $trainerB = Trainer::factory()->create([
            'gym_id' => $gymB->id,
            'email' => 'tenant.b@example.com',
            'user_id' => null,
        ]);

        $this->artisan('identity:backfill-trainer-users', ['--gym-id' => (string) $gymA->id])
            ->assertSuccessful();

        $this->assertSame($userA->id, (int) $trainerA->fresh()->user_id);
        $this->assertNull($trainerB->fresh()->user_id);
        $this->assertSame(0, $userB->fresh()->gyms()->whereKey($gymA->id)->count());

        $this->artisan('identity:backfill-trainer-users', ['--gym-id' => (string) $gymB->id])
            ->assertSuccessful();
        $this->assertSame($userB->id, (int) $trainerB->fresh()->user_id);
        $this->assertSame(0, $userB->fresh()->gyms()->whereKey($gymA->id)->count());
    }

    #[Test]
    public function historical_trainer_attendance_is_folded_onto_the_linked_user_by_the_contract(): void
    {
        $gymA = Gym::factory()->create();
        $gymB = Gym::factory()->create();
        $trainerA = Trainer::factory()->create([
            'gym_id' => $gymA->id,
            'email' => 'history.a@example.com',
            'user_id' => null,
        ]);
        $trainerB = Trainer::factory()->create([
            'gym_id' => $gymB->id,
            'email' => 'history.b@example.com',
            'user_id' => null,
        ]);

        $firstCheckIn = now()->subDays(3)->setTime(9, 0);
        Attendances::query()->create([
            'gym_id' => $gymA->id,
            'attendanceable_type' => Trainer::class,
            'attendanceable_id' => $trainerA->id,
            'check_in_time' => $firstCheckIn,
            'status' => AttendanceStatus::Present,
            'check_in_result' => 'granted',
        ]);
        Attendances::query()->create([
            'gym_id' => $gymB->id,
            'attendanceable_type' => Trainer::class,
            'attendanceable_id' => $trainerB->id,
            'check_in_time' => now()->subDays(2),
            'status' => AttendanceStatus::Present,
            'check_in_result' => 'granted',
        ]);

        $this->artisan('identity:backfill-trainer-users')->assertSuccessful();

        $migration = require database_path(
            'migrations/2026_11_29_100000_remap_historical_trainer_attendance_to_users.php'
        );
        $migration->up();

        $userA = User::query()->where('email', 'history.a@example.com')->firstOrFail();
        $historical = Attendances::query()
            ->where('gym_id', $gymA->id)
            ->where('attendanceable_type', User::class)
            ->where('attendanceable_id', $userA->id)
            ->get();

        $this->assertCount(1, $historical);
        $this->assertTrue($historical->first()->check_in_time->equalTo($firstCheckIn));
        $this->assertSame(AttendanceStatus::Present, $historical->first()->status);
        $this->assertSame(
            0,
            Attendances::query()->where('attendanceable_type', \App\Models\Trainer::class)->count()
        );
    }

    #[Test]
    public function the_seeder_writes_the_staged_trainer_user_link(): void
    {
        $gym = Gym::factory()->create();
        $user = User::factory()->create(['email' => 'seeded.trainer@example.com']);

        $method = new ReflectionMethod(UserRoleAssignmentSeeder::class, 'createTrainerProfile');
        $method->setAccessible(true);
        $method->invoke(new UserRoleAssignmentSeeder(), $user, [
            'specialization' => 'Weight Training',
        ], $gym->id);

        $this->assertDatabaseHas('trainers', [
            'gym_id' => $gym->id,
            'email' => 'seeded.trainer@example.com',
            'user_id' => $user->id,
        ]);
    }
}
