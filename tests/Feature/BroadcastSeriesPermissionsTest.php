<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DefaultRole;
use App\Models\Gym;
use App\Models\Permission;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class BroadcastSeriesPermissionsTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    #[Test]
    public function the_migration_creates_and_grants_series_permissions_to_gym_administrators(): void
    {
        $gym = Gym::factory()->create();

        $globalRoles = [DefaultRole::SUPER_ADMIN->value, DefaultRole::ADMIN->value];
        $tenantRoles = [DefaultRole::GYM_OWNER->value, DefaultRole::MANAGER->value];
        $unauthorizedRoles = [DefaultRole::RECEPTIONIST->value, DefaultRole::TRAINER->value];

        $roleIds = [];
        foreach ($globalRoles as $name) {
            $roleIds[$name] = Role::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ])->id;
        }

        foreach ([...$tenantRoles, ...$unauthorizedRoles] as $name) {
            $roleIds[$name] = Role::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
                'gym_id' => $gym->id,
            ])->id;
        }

        $migration = require database_path('migrations/2026_12_12_000000_create_broadcast_series_permissions.php');
        $migration->up();

        $names = [
            'view_any_broadcast_series',
            'view_broadcast_series',
            'update_broadcast_series',
        ];

        foreach ($names as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name, 'guard_name' => 'web']);
        }

        /** @var array<int, int> $permissionIds */
        $permissionIds = Permission::query()->whereIn('name', $names)->pluck('id')->all();

        $administrators = [...$globalRoles, DefaultRole::GYM_OWNER->value];

        foreach ($permissionIds as $permissionId) {
            foreach ($administrators as $roleName) {
                $this->assertDatabaseHas('role_has_permissions', [
                    'permission_id' => $permissionId,
                    'role_id' => $roleIds[$roleName],
                ]);
            }

            foreach ($unauthorizedRoles as $roleName) {
                $this->assertDatabaseMissing('role_has_permissions', [
                    'permission_id' => $permissionId,
                    'role_id' => $roleIds[$roleName],
                ]);
            }
        }

        // Managers may inspect series but must not manage them.
        /** @var array<int, int> $viewIds */
        $viewIds = Permission::query()
            ->whereIn('name', ['view_any_broadcast_series', 'view_broadcast_series'])
            ->pluck('id')
            ->all();

        foreach ($viewIds as $permissionId) {
            $this->assertDatabaseHas('role_has_permissions', [
                'permission_id' => $permissionId,
                'role_id' => $roleIds[DefaultRole::MANAGER->value],
            ]);
        }

        /** @var int $updateId */
        $updateId = Permission::query()->where('name', 'update_broadcast_series')->value('id');
        $this->assertDatabaseMissing('role_has_permissions', [
            'permission_id' => $updateId,
            'role_id' => $roleIds[DefaultRole::MANAGER->value],
        ]);
    }
}
