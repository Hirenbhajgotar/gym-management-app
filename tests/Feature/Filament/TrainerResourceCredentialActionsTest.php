<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\BiometricDevicePurpose;
use App\Enums\BiometricDeviceStatusEnum;
use App\Enums\BiometricProvidersEnum;
use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\TrainerResource\Pages\ManageTrainers;
use App\Models\BiometricDevice;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Trainer;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class TrainerResourceCredentialActionsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function trainer_table_renders_credential_actions_without_lazy_loading_violation(): void
    {
        Model::preventLazyLoading(true);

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

        BiometricDevice::factory()->create([
            'gym_id' => $gym->id,
            'status' => BiometricDeviceStatusEnum::Active,
            'is_enabled' => true,
            'adms_enabled' => true,
            'provider_type' => BiometricProvidersEnum::DeviceNative,
            'purpose' => BiometricDevicePurpose::AttendanceOnly,
        ]);

        $trainerUser = User::factory()->create(['name' => 'Tess Trainer']);
        $gym->users()->attach($trainerUser->id, ['role' => DefaultRole::TRAINER->value]);
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $trainerUser->id]);
        Trainer::factory()->create(['gym_id' => $gym->id]);
        $trainer = Trainer::query()->whereKey($trainer->id)->get()->firstOrFail();

        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($gym);

        $table = Livewire::test(ManageTrainers::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$trainer]);

        foreach ([
            'enroll_biometric',
            'biometric_credential_status',
            'reenroll_biometric',
            'deenroll_biometric',
            'withdraw_biometric_consent',
            'offboard_staff',
        ] as $actionName) {
            $table->assertTableActionVisible($actionName, record: $trainer);
        }

        $group = collect($table->instance()->getTable()->getActions())
            ->first(fn (mixed $action): bool => $action instanceof ActionGroup);

        $this->assertNotNull($group, 'Credential actions must be grouped into a single ActionGroup.');
        $this->assertSame([
            'enroll_biometric',
            'biometric_credential_status',
            'reenroll_biometric',
            'deenroll_biometric',
            'withdraw_biometric_consent',
            'offboard_staff',
            'request_biometric_consent',
            'copy_staff_consent_link',
        ], collect($group->getActions())->map(fn (mixed $action): string => $action->getName())->all());
    }
}
