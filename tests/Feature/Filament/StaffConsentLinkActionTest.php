<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\TrainerResource\Pages\ManageTrainers;
use App\Jobs\SendStaffBiometricConsentNotificationJob;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Trainer;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class StaffConsentLinkActionTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function an_owner_can_copy_a_consent_link_for_a_trainer(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        foreach (['view_any_trainer', 'view_any_user', 'update_user'] as $permissionName) {
            $permission = Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            $ownerRole->givePermissionTo($permission);
        }

        $owner = User::factory()->create();
        $gym->users()->attach($owner->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);

        $trainerUser = User::factory()->create(['name' => 'Link Trainer']);
        $gym->users()->attach($trainerUser->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $trainerUser->id]);

        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym);

        Livewire::test(ManageTrainers::class)
            ->assertTableActionVisible('copy_staff_consent_link', $trainer)
            ->callTableAction('copy_staff_consent_link', $trainer)
            ->assertNotified('Consent link copied');
    }

    #[Test]
    public function an_owner_can_request_a_staff_consent_link_by_email(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        foreach (['view_any_trainer', 'view_any_user', 'update_user'] as $permissionName) {
            $permission = Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            $ownerRole->givePermissionTo($permission);
        }

        $owner = User::factory()->create();
        $gym->users()->attach($owner->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);

        $trainerUser = User::factory()->create(['email' => 'request.trainer@example.com']);
        $gym->users()->attach($trainerUser->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $trainerUser->id]);

        Queue::fake();

        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym);

        Livewire::test(ManageTrainers::class)
            ->callTableAction('request_biometric_consent', $trainer, data: [
                'send_email' => true,
                'send_whatsapp' => false,
            ])
            ->assertNotified('Consent request queued');

        Queue::assertPushed(SendStaffBiometricConsentNotificationJob::class, function (SendStaffBiometricConsentNotificationJob $job) use ($trainerUser, $gym): bool {
            return $job->staff->is($trainerUser)
                && $job->gym->is($gym)
                && $job->sendEmail
                && ! $job->sendWhatsApp;
        });
    }

    #[Test]
    public function an_owner_can_request_a_staff_consent_link_by_whatsapp(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        foreach (['view_any_trainer', 'view_any_user', 'update_user'] as $permissionName) {
            $permission = Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            $ownerRole->givePermissionTo($permission);
        }

        $owner = User::factory()->create();
        $gym->users()->attach($owner->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $owner->assignRole($ownerRole);

        $trainerUser = User::factory()->create(['phone' => '+919876543210']);
        $gym->users()->attach($trainerUser->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $trainerUser->id]);

        Queue::fake();

        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym);

        Livewire::test(ManageTrainers::class)
            ->callTableAction('request_biometric_consent', $trainer, data: [
                'send_email' => false,
                'send_whatsapp' => true,
            ]);

        Queue::assertPushed(SendStaffBiometricConsentNotificationJob::class, function (SendStaffBiometricConsentNotificationJob $job) use ($trainerUser, $gym): bool {
            return $job->staff->is($trainerUser)
                && $job->gym->is($gym)
                && ! $job->sendEmail
                && $job->sendWhatsApp;
        });
    }

    #[Test]
    public function a_trainer_cannot_request_or_copy_consent_for_another_staff_member(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        SpatieRole::findOrCreate(DefaultRole::TRAINER->value, 'web');

        $actor = User::factory()->create();
        $gym->users()->attach($actor->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $actor->assignRole(DefaultRole::TRAINER->value);

        $targetUser = User::factory()->create();
        $gym->users()->attach($targetUser->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $target = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $targetUser->id]);

        $this->assertFalse(
            $actor->can('manageStaffBiometricCredential', $targetUser),
            'A trainer must never be allowed to request or copy another staff member\'s consent link.'
        );

        $managerRole = SpatieRole::findOrCreate(DefaultRole::MANAGER->value, 'web');
        $manager = User::factory()->create();
        $gym->users()->attach($manager->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);
        $manager->assignRole($managerRole);

        $this->assertTrue($manager->can('manageStaffBiometricCredential', $targetUser));
    }
}
