<?php

declare(strict_types=1);

namespace Tests\Feature\Permissions;

use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Permissions\Pages\ManagerPermissionsPage;
use App\Filament\Admin\Clusters\Permissions\Pages\ReceptionistPermissionsPage;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\User;
use App\Services\PermissionDiscoveryService;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AutoDiscoverPermissionsTest extends PermissionsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->gymOwner);

        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        Filament::setTenant($this->gym);
    }

    #[Test]
    public function manager_permissions_page_loads(): void
    {
        $this->actingAs($this->gymOwner);

        Livewire::test(ManagerPermissionsPage::class)
            ->assertSuccessful();
    }

    #[Test]
    public function receptionist_permissions_page_loads(): void
    {
        $this->actingAs($this->gymOwner);

        Livewire::test(ReceptionistPermissionsPage::class)
            ->assertSuccessful();
    }

    #[Test]
    public function manager_page_shows_resource_sections(): void
    {
        $this->actingAs($this->gymOwner);

        $service = resolve(PermissionDiscoveryService::class);
        $resources = $service->getDiscoveredResourcesForRole(DefaultRole::MANAGER);

        $component = Livewire::test(ManagerPermissionsPage::class);

        foreach (array_slice(array_keys($resources), 0, 3) as $slug) {
            $sectionLabel = ucwords(str_replace('_', ' ', $slug));
            $component->assertSee($sectionLabel);
        }
    }

    #[Test]
    public function receptionist_page_hides_manager_only_sections(): void
    {
        $this->actingAs($this->gymOwner);

        $managerService = resolve(PermissionDiscoveryService::class);
        $managerResources = $managerService->getDiscoveredResourcesForRole(DefaultRole::MANAGER);
        $receptionistResources = $managerService->getDiscoveredResourcesForRole(DefaultRole::RECEPTIONIST);

        $managerOnlySlugs = array_diff(array_keys($managerResources), array_keys($receptionistResources));

        $component = Livewire::test(ReceptionistPermissionsPage::class);

        // Manager-only resources should NOT have form fields on the receptionist page.
        // The form data keys follow the pattern "{slug}_permissions".
        $formDataKeys = array_keys($component->get('data'));
        foreach ($managerOnlySlugs as $slug) {
            $fieldName = $slug . '_permissions';
            $this->assertNotContains(
                $fieldName,
                $formDataKeys,
                "Manager-only resource '{$slug}' should not have a form field on receptionist page"
            );
        }
    }

    #[Test]
    public function save_permissions_persists_to_database(): void
    {
        $this->actingAs($this->gymOwner);

        $service = resolve(PermissionDiscoveryService::class);
        $resources = $service->getDiscoveredResourcesForRole(DefaultRole::MANAGER);

        if (blank($resources)) {
            $this->markTestSkipped('No discovered resources for manager role');
        }

        $firstResource = reset($resources);
        $permToCheck = $firstResource['permissions'][0] ?? null;
        $resourceKey = array_key_first($resources);

        if ($permToCheck === null) {
            $this->markTestSkipped('No permissions found for manager resources');
        }

        Permission::query()->firstOrCreate(['name' => $permToCheck, 'guard_name' => 'web']);

        Livewire::test(ManagerPermissionsPage::class)
            ->set('data', array_merge(
                array_fill_keys(array_keys($resources), []),
                [$resourceKey . '_permissions' => [$permToCheck]]
            ))
            ->call('save');

        // The save() method may silently fail if setPermissionsTeamId is missing.
        // Verify the permission-to-role assignment via raw DB to avoid Spatie cache issues.
        setPermissionsTeamId($this->gymId);

        $role = Role::query()->where('name', 'manager')
            ->where('gym_id', $this->gymId)
            ->first();

        // Reload to get fresh data from DB
        $role->refresh();

        $this->assertContains(
            $permToCheck,
            $role->permissions->pluck('name')->toArray(),
            "Permission '{$permToCheck}' should be assigned to manager role after save. Role ID: {$role->id}"
        );
    }

    #[Test]
    public function reset_to_default_restores_permissions(): void
    {
        $this->actingAs($this->gymOwner);

        $service = resolve(PermissionDiscoveryService::class);
        $resources = $service->getDiscoveredResourcesForRole(DefaultRole::MANAGER);

        if (blank($resources)) {
            $this->markTestSkipped('No discovered resources for manager role');
        }

        $firstResource = reset($resources);
        $permToCheck = $firstResource['permissions'][0] ?? null;

        if ($permToCheck === null) {
            $this->markTestSkipped('No permissions found for manager resources');
        }

        Permission::query()->firstOrCreate(['name' => $permToCheck, 'guard_name' => 'web']);

        Livewire::test(ManagerPermissionsPage::class)
            ->set('data', array_merge(
                array_fill_keys(array_keys($resources), []),
                [array_key_first($resources) . '_permissions' => [$permToCheck]]
            ))
            ->call('save');

        Livewire::test(ManagerPermissionsPage::class)
            ->callAction('reset_permissions');

        // Clear Spatie permission cache so relationship reflects the fresh DB state
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $defaultPerms = $service->getDefaultPermissionsForRole(DefaultRole::MANAGER);
        $role = Role::query()->where('name', 'manager')
            ->where('gym_id', $this->gymId)
            ->first();

        // Force reload permissions relationship from DB (avoids Spatie findByName cache issues)
        $role->load('permissions');
        $rolePermissionNames = $role->permissions->pluck('name')->toArray();

        foreach ($defaultPerms as $defaultPerm) {
            $this->assertContains(
                $defaultPerm->name,
                $rolePermissionNames,
                "Default permission '{$defaultPerm->name}' should be restored after reset"
            );
        }
    }

    #[Test]
    public function other_permissions_section_shows_unmatched_permissions(): void
    {
        $this->actingAs($this->gymOwner);

        $customPermName = 'custom_unmatched_permission_' . fake()->unique()->numerify();
        $permission = Permission::query()->firstOrCreate(['name' => $customPermName, 'guard_name' => 'web']);

        $role = Role::query()->firstOrCreate(['name' => 'manager', 'guard_name' => 'web', 'gym_id' => $this->gymId]);
        $role->givePermissionTo($permission);

        $service = resolve(PermissionDiscoveryService::class);
        $otherPerms = $service->getOtherPermissions(
            DefaultRole::MANAGER,
            $role->permissions
        );

        $foundInOther = false;
        foreach ($otherPerms as $group) {
            if (in_array($customPermName, $group['permissions'], true)) {
                $foundInOther = true;
                break;
            }
        }

        $this->assertTrue(
            $foundInOther,
            "Unmatched permission '{$customPermName}' should appear in 'Other' section"
        );
    }

    #[Test]
    public function widgets_tab_shows_discovered_widgets(): void
    {
        $this->actingAs($this->gymOwner);

        $service = resolve(PermissionDiscoveryService::class);
        $widgets = $service->getDiscoveredWidgetsForRole(DefaultRole::MANAGER);

        $component = Livewire::test(ManagerPermissionsPage::class);

        // Widgets are now rendered in a single combined section with a
        // CheckboxList. Verify the permission names appear as option labels.
        if (filled($widgets)) {
            $firstWidget = reset($widgets);
            foreach ($firstWidget['permissions'] as $permName) {
                $component->assertSee(substr(ucfirst(str_replace('_', ' ', $permName)), strlen('widget_')));
            }
        }

        $component->assertSee('Widgets');
    }

    #[Test]
    public function pages_tab_shows_discovered_pages(): void
    {
        $this->actingAs($this->gymOwner);

        $service = resolve(PermissionDiscoveryService::class);
        $pages = $service->getDiscoveredPagesForRole(DefaultRole::MANAGER);

        $component = Livewire::test(ManagerPermissionsPage::class);

        // Pages are now rendered in a single combined section with a
        // CheckboxList. Verify the permission names appear as option labels.
        if (filled($pages)) {
            $firstPage = reset($pages);
            foreach ($firstPage['permissions'] as $permName) {
                $component->assertSee(substr(ucfirst(str_replace('_', ' ', $permName)), strlen('page_')));
            }
        }

        $component->assertSee('Pages');
    }

    #[Test]
    public function test_gym_owner_permission_save_invalidates_only_the_current_gym_cache(): void
    {
        $managerUser = User::factory()->create();
        $managerRole = Role::query()->firstOrCreate([
            'name' => 'manager',
            'guard_name' => 'web',
            'gym_id' => $this->gymId,
        ]);
        setPermissionsTeamId($this->gymId);
        $managerUser->assignRole($managerRole);
        $managerUser->gyms()->attach($this->gym, ['role' => 'manager', 'active' => true]);

        $service = resolve(PermissionDiscoveryService::class);
        $resources = $service->getDiscoveredResourcesForRole(DefaultRole::MANAGER);

        if (blank($resources)) {
            $this->markTestSkipped('No discovered resources for manager role');
        }

        $firstResource = reset($resources);
        $permissionName = $firstResource['permissions'][0] ?? null;

        if ($permissionName === null) {
            $this->markTestSkipped('No permissions found for manager resources');
        }

        $permission = Permission::query()->firstOrCreate([
            'name' => $permissionName,
            'guard_name' => 'web',
        ]);
        $managerRole->revokePermissionTo($permission);

        /** @var \App\Permissions\TeamPermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $gymKey = "spatie.permission.cache.gym.{$this->gymId}";
        $registrar->getPermissions();
        $this->assertNotNull($registrar->getCacheStore()->get($gymKey));

        $otherGym = Gym::factory()->create();
        $otherGymKey = "spatie.permission.cache.gym.{$otherGym->id}";
        $registrar->getCacheStore()->put($otherGymKey, ['sentinel' => true], 3600);

        Livewire::test(ManagerPermissionsPage::class)
            ->set('data', array_merge(
                array_fill_keys(array_keys($resources), []),
                [array_key_first($resources) . '_permissions' => [$permissionName]]
            ))
            ->call('save');

        $this->assertNull(
            $registrar->getCacheStore()->get($gymKey),
            'Saving staff permissions must flush the current gym cache.'
        );
        $this->assertNotNull(
            $registrar->getCacheStore()->get($otherGymKey),
            'Saving staff permissions must not flush another gym cache.'
        );
        $this->assertTrue(
            $managerUser->fresh()->can($permissionName),
            'Staff must see the new permission on the next request without a manual flush.'
        );
    }
}
