<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Models\Gym;
use App\Models\Trainer;
use App\Models\User;
use App\Services\Biometric\BiometricConsentUrlFactory;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class StaffBiometricConsentLinkTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function a_staff_member_can_give_consent_through_a_signed_staff_link(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);

        $staff = User::factory()->create(['name' => 'Trainer Consent', 'email' => 'consent.trainer@example.com']);
        $gym->users()->attach($staff->id, [
            'role' => DefaultRole::TRAINER->value,
            'active' => true,
        ]);
        SpatieRole::findOrCreate(DefaultRole::TRAINER->value, 'web');
        $staff->assignRole(DefaultRole::TRAINER->value);

        Trainer::factory()->create([
            'gym_id' => $gym->id,
            'user_id' => $staff->id,
            'email' => $staff->email,
        ]);

        $url = BiometricConsentUrlFactory::makeForStaff($staff, $gym);

        $this->get($url)
            ->assertOk()
            ->assertSee('Staff Authorization')
            ->assertSee('Trainer Consent');

        $this->post($url, [
            'staff_user_id' => $staff->id,
            'gym_id' => $gym->id,
            'consented' => '1',
        ])
            ->assertOk()
            ->assertSee('Consent Recorded')
            ->assertSee('Trainer Consent');

        $this->get($url)
            ->assertOk()
            ->assertSee('Consent Already Recorded')
            ->assertSee('Trainer Consent');

        $this->assertDatabaseHas('biometric_consents', [
            'user_id' => $staff->id,
            'gym_id' => $gym->id,
            'gym_member_id' => null,
        ]);
    }
}
