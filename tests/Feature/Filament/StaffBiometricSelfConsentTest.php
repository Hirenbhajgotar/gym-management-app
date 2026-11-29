<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Filament\Staff\Pages\Dashboard;
use App\Models\BiometricConsent;
use App\Models\Gym;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffBiometricSelfConsentTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    public function test_a_staff_member_gives_biometric_consent_themselves_from_the_staff_panel(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);

        $staff = User::factory()->create(['name' => 'Consenting Manager']);
        $gym->users()->attach($staff->id, ['role' => DefaultRole::MANAGER->value, 'active' => true]);
        $staff->assignRole(SpatieRole::findOrCreate(DefaultRole::MANAGER->value, 'web'));

        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('staff'));
        Filament::setTenant($gym);

        Livewire::test(Dashboard::class)->callAction('give_biometric_consent');

        $consent = BiometricConsent::query()
            ->where('gym_id', $gym->id)
            ->where('user_id', $staff->id)
            ->firstOrFail();

        $this->assertNull($consent->revoked_at);
        $this->assertSame($staff->id, $consent->user_id);

        $activity = Activity::query()
            ->where('log_name', 'biometric')
            ->where('properties->event', 'staff_biometric_consent_recorded')
            ->firstOrFail();

        // The staff member is both the subject and the causer: no operator can
        // record consent on their behalf through this surface.
        $this->assertSame($staff->id, $activity->causer_id);
        $this->assertSame($staff->id, $activity->subject_id);
    }
}
