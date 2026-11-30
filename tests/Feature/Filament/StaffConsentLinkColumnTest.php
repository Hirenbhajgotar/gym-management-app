<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\ManagerResource\Pages\ListManagers;
use App\Filament\Admin\Resources\ReceptionistResource\Pages\ListReceptionists;
use App\Filament\Admin\Resources\TrainerResource\Pages\ManageTrainers;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Trainer;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class StaffConsentLinkColumnTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function trainer_table_exposes_a_copyable_signed_consent_link(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        foreach (['view_any_trainer', 'view_any_user', 'update_user'] as $name) {
            $ownerRole->givePermissionTo(Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value, 'active' => true]);
        $owner->assignRole($ownerRole);

        $trainerUser = User::factory()->create(['name' => 'Copy Trainer']);
        $trainerUser->gyms()->attach($gym->id, ['role' => DefaultRole::TRAINER->value, 'active' => true]);
        $trainer = Trainer::factory()->create(['gym_id' => $gym->id, 'user_id' => $trainerUser->id]);

        $this->actingAs($owner);
        Filament::setTenant($gym);

        $component = Livewire::test(ManageTrainers::class);
        $columns = $component->instance()->getTable()->getColumns();

        $this->assertArrayHasKey('consent_link', $columns);

        $column = $columns['consent_link'];
        $this->assertTrue($column->isCopyable(''));

        $state = (string) $column->record($trainer)->getState();
        $this->assertStringContainsString('staff_user_id=' . $trainerUser->id, $state);
        $this->assertStringContainsString('/consent/biometric', $state);
    }

    #[Test]
    public function manager_and_receptionist_tables_expose_the_copyable_consent_link(): void
    {
        $gym = Gym::factory()->create();
        setPermissionsTeamId($gym->id);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $ownerRole = SpatieRole::findOrCreate(DefaultRole::GYM_OWNER->value, 'web');
        SpatieRole::findOrCreate(DefaultRole::MANAGER->value, 'web');
        SpatieRole::findOrCreate(DefaultRole::RECEPTIONIST->value, 'web');
        foreach (['view_any_manager', 'view_any_receptionist', 'view_any_user'] as $name) {
            $ownerRole->givePermissionTo(Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $owner->gyms()->attach($gym->id, ['role' => DefaultRole::GYM_OWNER->value, 'active' => true]);
        $owner->assignRole($ownerRole);

        $this->actingAs($owner);
        Filament::setTenant($gym);

        foreach ([ListManagers::class, ListReceptionists::class] as $page) {
            $columns = Livewire::test($page)->assertSuccessful()->instance()->getTable()->getColumns();
            $this->assertArrayHasKey('consent_link', $columns);
            $this->assertTrue($columns['consent_link']->isCopyable(''));
        }
    }
}
