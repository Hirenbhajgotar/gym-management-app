<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Models\Gym;
use App\Models\User;
use App\Support\Biometrics\StaffCredentialPolicy;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffCredentialPolicyTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_a_staff_pivot_role_alone_does_not_make_an_owner_or_admin_eligible_for_a_credential(): void
    {
        foreach ([DefaultRole::GYM_OWNER, DefaultRole::ADMIN, DefaultRole::SUPER_ADMIN] as $elevatedRole) {
            $gym = Gym::factory()->create();
            setPermissionsTeamId($gym->id);

            $user = User::factory()->create();
            $gym->users()->attach($user->id, [
                'role' => DefaultRole::MANAGER->value,
                'active' => true,
            ]);
            $user->assignRole(SpatieRole::findOrCreate($elevatedRole->value, 'web'));

            $this->assertFalse(
                StaffCredentialPolicy::isStaffAt($user, $gym->id),
                $elevatedRole->value . ' must not receive a staff terminal credential.'
            );
        }
    }

    public function test_an_active_manager_pivot_role_still_makes_a_user_eligible(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);

        $manager = User::factory()->create();
        $gym->users()->attach($manager->id, [
            'role' => DefaultRole::MANAGER->value,
            'active' => true,
        ]);
        $manager->assignRole(SpatieRole::findOrCreate(DefaultRole::MANAGER->value, 'web'));

        $this->assertTrue(StaffCredentialPolicy::isStaffAt($manager, $gym->id));
    }
}
