<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Biometrics\Exceptions\BiometricConsentRequiredException;
use App\Biometrics\Services\StaffBiometricEnrollmentService;
use App\Biometrics\Support\StaffCredentialPolicy;
use App\Enums\AdmsCommandStatusEnum;
use App\Enums\AttendanceStatus;
use App\Enums\BiometricDevicePurpose;
use App\Enums\BiometricDeviceStatusEnum;
use App\Enums\BiometricProvidersEnum;
use App\Enums\BiometricTemplateSyncStatusEnum;
use App\Enums\BiometricTypeEnum;
use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\ManagerResource\Pages\ListManagers;
use App\Filament\Admin\Resources\ReceptionistResource\Pages\ListReceptionists;
use App\Filament\Admin\Resources\TrainerResource\Pages\ManageTrainers;
use App\Models\AdmsDeviceCommand;
use App\Models\Attendances;
use App\Models\BiometricConsent;
use App\Models\BiometricDevice;
use App\Models\BiometricTemplate;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Trainer;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

class StaffBiometricEnrollmentTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected Gym $gym;

    protected User $owner;

    protected User $manager;

    protected BiometricDevice $device;

    protected StaffBiometricEnrollmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        setPermissionsTeamId($this->gym->id);

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        foreach (['update_user', 'view_any_user', 'view_any_trainer'] as $permissionName) {
            $permission = Permission::query()->firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
            $ownerRole->givePermissionTo($permission);
        }

        $this->owner = User::factory()->create();
        $this->gym->users()->attach($this->owner->id, ['role' => DefaultRole::GYM_OWNER->value]);
        $this->owner->assignRole($ownerRole);

        SpatieRole::findOrCreate(DefaultRole::RECEPTIONIST->value, 'web');
        SpatieRole::findOrCreate(DefaultRole::TRAINER->value, 'web');

        $managerRole = SpatieRole::findOrCreate(DefaultRole::MANAGER->value, 'web');
        $this->manager = User::factory()->create(['name' => 'Dana Manager']);
        $this->gym->users()->attach($this->manager->id, ['role' => DefaultRole::MANAGER->value]);
        $this->manager->assignRole($managerRole);

        $this->device = BiometricDevice::factory()->create([
            'gym_id' => $this->gym->id,
            'status' => BiometricDeviceStatusEnum::Active,
            'is_enabled' => true,
            'adms_enabled' => true,
            'provider_type' => BiometricProvidersEnum::DeviceNative,
            'purpose' => BiometricDevicePurpose::AttendanceOnly,
        ]);

        $this->service = app(StaffBiometricEnrollmentService::class);
    }

    protected function grantConsent(User $staff): BiometricConsent
    {
        return BiometricConsent::query()->create([
            'gym_id' => $this->gym->id,
            'user_id' => $staff->id,
            'consented_at' => now(),
            'ip_address' => '127.0.0.1',
            'version' => '1.0',
        ]);
    }

    protected function seedAttendance(User $staff): Attendances
    {
        return $staff->attendances()->create([
            'gym_id' => $this->gym->id,
            'device_id' => $this->device->id,
            'check_in_time' => now()->subHours(3),
            'check_out_time' => now()->subHour(),
            'status' => AttendanceStatus::Completed,
            'check_in_result' => 'granted',
            'check_in_method' => 'biometric',
        ]);
    }

    #[Test]
    public function enrollment_requires_recorded_staff_consent(): void
    {
        try {
            $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);
            $this->fail('Enrollment without consent must be refused.');
        } catch (BiometricConsentRequiredException) {
            // expected
        }

        $this->assertDatabaseMissing('biometric_templates', ['user_id' => $this->manager->id]);
        $this->assertDatabaseMissing('adms_device_commands', ['device_id' => $this->device->id, 'command_type' => 'user_add']);
    }

    #[Test]
    public function enrollment_uses_a_prefixed_pin_and_the_configured_device_privilege(): void
    {
        $this->grantConsent($this->manager);
        $this->device->forceFill(['provider_config' => ['adms_admin_privilege' => 7]])->saveQuietly();

        $template = $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);

        $expectedPin = StaffCredentialPolicy::pin($this->manager);
        $this->assertSame('STAFF-' . $this->manager->id, $expectedPin);
        $this->assertSame($this->manager->id, (int) $template->user_id);
        $this->assertNull($template->gym_member_id);
        $this->assertSame($expectedPin, $template->resolvedCommandPin());

        /** @var AdmsDeviceCommand $command */
        $command = AdmsDeviceCommand::query()->where('device_id', $this->device->id)->where('command_type', 'user_add')->firstOrFail();
        $this->assertSame(AdmsCommandStatusEnum::PENDING, $command->status);
        $this->assertSame([
            'Pin' => $expectedPin,
            'Name' => 'Dana Manager',
            'Privilege' => 7,
            'subject_type' => 'staff',
            'staff_user_id' => $this->manager->id,
        ], $command->command_payload);
    }

    #[Test]
    public function enrollment_defaults_the_privilege_to_fourteen_per_device(): void
    {
        $this->grantConsent($this->manager);

        $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);

        /** @var AdmsDeviceCommand $command */
        $command = AdmsDeviceCommand::query()->where('device_id', $this->device->id)->firstOrFail();
        $this->assertSame(14, $command->command_payload['Privilege']);

        $this->assertTrue(Activity::query()
            ->where('log_name', 'biometric')
            ->where('subject_id', $this->manager->id)
            ->where('properties->event', 'terminal_privilege_granted')
            ->where('properties->privilege', 14)
            ->exists(), 'Privilege grants must leave an audit entry.');
    }

    #[Test]
    public function re_enrollment_supersedes_the_old_credential_and_queues_a_new_privileged_grant(): void
    {
        $this->grantConsent($this->manager);

        $first = $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);
        $second = $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);

        $this->assertSame(BiometricTemplateSyncStatusEnum::Superseded, $first->refresh()->sync_status);
        $this->assertFalse($first->is_active);
        $this->assertSame(BiometricTemplateSyncStatusEnum::Pending, $second->refresh()->sync_status);
        $this->assertSame(2, AdmsDeviceCommand::query()->where('device_id', $this->device->id)->where('command_type', 'user_add')->count());
        $this->assertSame(14, AdmsDeviceCommand::query()->where('device_id', $this->device->id)->where('command_type', 'user_add')->latest('id')->firstOrFail()->command_payload['Privilege']);
    }

    #[Test]
    public function consent_withdrawal_removes_the_credential_and_privilege_but_keeps_attendance(): void
    {
        $this->grantConsent($this->manager);
        $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);
        $attendance = $this->seedAttendance($this->manager);

        $this->service->withdrawConsent($this->manager, $this->gym->id, $this->owner);

        $this->assertNotNull(BiometricConsent::query()->where('user_id', $this->manager->id)->firstOrFail()->revoked_at);
        $this->assertSame(0, BiometricTemplate::query()->where('user_id', $this->manager->id)->where('is_active', true)->count());
        $this->assertDatabaseHas('adms_device_commands', [
            'device_id' => $this->device->id,
            'command_type' => 'user_delete',
            'command_payload->Pin' => StaffCredentialPolicy::pin($this->manager),
            'command_payload->Privilege' => 0,
            'command_payload->subject_type' => 'staff',
        ]);
        $this->assertNotNull($attendance->refresh());
        $this->assertSame(1, Attendances::query()->where('attendanceable_type', User::class)->where('attendanceable_id', $this->manager->id)->count());

        $this->assertTrue(Activity::query()
            ->where('log_name', 'biometric')
            ->where('subject_id', $this->manager->id)
            ->where('properties->event', 'terminal_privilege_revoked')
            ->where('properties->reason', 'consent_withdrawn')
            ->exists(), 'Privilege revocations must leave an audit entry.');
    }

    #[Test]
    public function offboarding_revokes_every_credential_and_privilege_without_deleting_history(): void
    {
        $this->grantConsent($this->manager);
        $secondDevice = BiometricDevice::factory()->create([
            'gym_id' => $this->gym->id,
            'status' => BiometricDeviceStatusEnum::Active,
            'is_enabled' => true,
            'adms_enabled' => true,
            'provider_type' => BiometricProvidersEnum::DeviceNative,
            'purpose' => BiometricDevicePurpose::AttendanceOnly,
        ]);
        $this->service->enroll($this->manager, $this->device, $this->gym->id, BiometricTypeEnum::Fingerprint);
        $this->service->enroll($this->manager, $secondDevice, $this->gym->id, BiometricTypeEnum::Fingerprint);
        $this->seedAttendance($this->manager);

        $this->service->offboard($this->manager, $this->gym->id, $this->owner);

        $this->assertSame(2, AdmsDeviceCommand::query()->where('command_type', 'user_delete')->where('command_payload->subject_type', 'staff')->count());
        $this->assertSame(0, BiometricTemplate::query()->where('user_id', $this->manager->id)->where('is_active', true)->count());
        $this->assertSame(1, Attendances::query()->where('attendanceable_type', User::class)->where('attendanceable_id', $this->manager->id)->count());
    }

    #[Test]
    public function a_staff_member_cannot_be_enrolled_on_another_tenants_device(): void
    {
        $otherGym = Gym::factory()->create();
        $otherDevice = BiometricDevice::factory()->create([
            'gym_id' => $otherGym->id,
            'status' => BiometricDeviceStatusEnum::Active,
            'is_enabled' => true,
            'adms_enabled' => true,
            'provider_type' => BiometricProvidersEnum::DeviceNative,
            'purpose' => BiometricDevicePurpose::AttendanceOnly,
        ]);
        $this->grantConsent($this->manager);

        try {
            $this->service->enroll($this->manager, $otherDevice, $otherGym->id, BiometricTypeEnum::Fingerprint);
            $this->fail('A user outside the device gym must be refused.');
        } catch (AuthorizationException) {
            // expected
        }

        $this->assertDatabaseMissing('adms_device_commands', ['device_id' => $otherDevice->id]);
        $this->assertDatabaseMissing('biometric_templates', ['user_id' => $this->manager->id, 'gym_id' => $otherGym->id]);
    }

    #[Test]
    public function manager_receptionist_and_trainer_resources_expose_credential_row_actions(): void
    {
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        $receptionist = User::factory()->create(['name' => 'Rae Receptionist']);
        $this->gym->users()->attach($receptionist->id, ['role' => DefaultRole::RECEPTIONIST->value]);

        $trainer = User::factory()->create(['name' => 'Tess Trainer']);
        $this->gym->users()->attach($trainer->id, ['role' => DefaultRole::TRAINER->value]);
        Trainer::factory()->create(['gym_id' => $this->gym->id, 'user_id' => $trainer->id]);

        $actionNames = [
            'enroll_biometric',
            'biometric_credential_status',
            'reenroll_biometric',
            'deenroll_biometric',
            'withdraw_biometric_consent',
            'offboard_staff',
        ];

        $managerTable = Livewire::test(ListManagers::class)->assertSuccessful();
        $receptionistTable = Livewire::test(ListReceptionists::class)->assertSuccessful();
        $trainerTable = Livewire::test(ManageTrainers::class)->assertSuccessful();

        foreach ($actionNames as $actionName) {
            $managerTable->assertTableActionExists($actionName, record: $this->manager);
            $receptionistTable->assertTableActionExists($actionName, record: $receptionist);
            $trainerTable->assertTableActionExists($actionName, record: Trainer::query()->where('user_id', $trainer->id)->firstOrFail());
        }
    }

    #[Test]
    public function the_enrollment_row_action_records_consent_before_queuing_a_staff_grant(): void
    {
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        Livewire::test(ListManagers::class)
            ->callTableAction('enroll_biometric', $this->manager, data: [
                'device_id' => $this->device->id,
                'biometric_type' => BiometricTypeEnum::Fingerprint->value,
                'consent_confirmed' => true,
            ]);

        $this->assertDatabaseHas('biometric_consents', ['gym_id' => $this->gym->id, 'user_id' => $this->manager->id, 'revoked_at' => null]);
        $this->assertDatabaseHas('biometric_templates', ['gym_id' => $this->gym->id, 'user_id' => $this->manager->id]);
        $command = AdmsDeviceCommand::query()->where('device_id', $this->device->id)->where('command_type', 'user_add')->firstOrFail();
        $this->assertSame(14, $command->command_payload['Privilege']);
    }

    #[Test]
    public function the_enrollment_row_action_refuses_when_consent_is_not_recorded(): void
    {
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($this->gym);

        Livewire::test(ListManagers::class)
            ->callTableAction('enroll_biometric', $this->manager, data: [
                'device_id' => $this->device->id,
                'biometric_type' => BiometricTypeEnum::Fingerprint->value,
            ]);

        $this->assertDatabaseMissing('biometric_templates', ['user_id' => $this->manager->id]);
        $this->assertDatabaseMissing('adms_device_commands', ['device_id' => $this->device->id, 'command_type' => 'user_add']);
    }
}
