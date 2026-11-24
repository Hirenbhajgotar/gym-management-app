<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\Permission;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

/**
 * The per-gym permission cache is keyed, so a "flush everything" call has to
 * reach both the base key and every per-gym variant. This is observable
 * behaviour with no other test reaching it.
 */
class TeamPermissionRegistrarCacheTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_forget_all_cached_permissions_flushes_the_base_and_per_gym_keys(): void
    {
        $gym = Gym::factory()->create();

        // The registrar enumerates gym ids from roles.gym_id, so a role has to
        // exist for the per-gym key to be discoverable and reported.
        Role::query()->create([
            'name' => 'gym_owner',
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);

        // A team context is the case that exposes the bug: the subclass
        // reassigns $this->cacheKey to the per-gym key, so "forget the base"
        // has to be explicit.
        setPermissionsTeamId($gym->id);

        /** @var PermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $store = $registrar->getCacheStore();

        /** @var string $baseKey */
        $baseKey = config('permission.cache.key');
        $gymKey = "{$baseKey}.gym.{$gym->id}";

        $store->put($baseKey, ['seeded' => 'base'], 3600);
        $store->put($gymKey, ['seeded' => 'gym'], 3600);

        // Preconditions: both keys really are populated.
        $this->assertNotNull($store->get($baseKey));
        $this->assertNotNull($store->get($gymKey));

        $flushed = $registrar->forgetAllCachedPermissions();

        $this->assertSame(1, $flushed, 'Exactly the one seeded gym key should be reported flushed.');
        $this->assertNull(
            $store->get($baseKey),
            'The base/global key must be flushed even under a team context.'
        );
        $this->assertNull($store->get($gymKey), 'The per-gym key must be flushed.');
    }

    #[Test]
    public function test_setting_the_same_team_id_twice_keeps_the_loaded_permission_collection(): void
    {
        $gym = Gym::factory()->create();
        $role = Role::query()->create([
            'name' => 'gym_owner_same_team_' . $gym->id,
            'guard_name' => 'web',
            'gym_id' => $gym->id,
        ]);
        $permission = Permission::query()->create([
            'name' => 'same_team_permission_' . $gym->id,
            'guard_name' => 'web',
        ]);
        $role->permissions()->attach($permission);

        /** @var \App\Permissions\TeamPermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($gym->id);
        $registrar->getPermissions();

        $property = new ReflectionProperty(PermissionRegistrar::class, 'permissions');
        $before = $property->getValue($registrar);

        $registrar->setPermissionsTeamId($gym->id);
        $after = $property->getValue($registrar);

        $this->assertSame($before, $after, 'Repeating the same team id must not null the loaded permissions.');
        $this->assertNotNull(
            $registrar->getCacheStore()->get("spatie.permission.cache.gym.{$gym->id}"),
            'Repeating the same team id must not forget the per-gym cache key.'
        );
    }

    #[Test]
    public function test_switching_team_id_changes_cache_key_and_scopes_permissions(): void
    {
        $gymA = Gym::factory()->create();
        $gymB = Gym::factory()->create();

        $permissionA = Permission::query()->create([
            'name' => 'permission_gym_a_' . $gymA->id,
            'guard_name' => 'web',
        ]);
        $permissionB = Permission::query()->create([
            'name' => 'permission_gym_b_' . $gymB->id,
            'guard_name' => 'web',
        ]);

        $roleA = Role::query()->create([
            'name' => 'role_gym_a_' . $gymA->id,
            'guard_name' => 'web',
            'gym_id' => $gymA->id,
        ]);
        $roleB = Role::query()->create([
            'name' => 'role_gym_b_' . $gymB->id,
            'guard_name' => 'web',
            'gym_id' => $gymB->id,
        ]);
        $roleA->permissions()->attach($permissionA);
        $roleB->permissions()->attach($permissionB);

        /** @var \App\Permissions\TeamPermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);

        $registrar->setPermissionsTeamId($gymA->id);
        $namesInA = $registrar->getPermissions()->pluck('name')->all();
        $this->assertContains($permissionA->name, $namesInA);
        $this->assertNotContains($permissionB->name, $namesInA);

        $registrar->setPermissionsTeamId($gymB->id);
        $namesInB = $registrar->getPermissions()->pluck('name')->all();
        $this->assertContains($permissionB->name, $namesInB);
        $this->assertNotContains($permissionA->name, $namesInB);

        $this->assertSame("spatie.permission.cache.gym.{$gymB->id}", $registrar->cacheKey);
        $this->assertSame(1, substr_count($registrar->cacheKey, '.gym.'));
    }

    #[Test]
    public function test_set_permissions_team_id_accepts_a_model_instance(): void
    {
        $gym = Gym::factory()->create();

        /** @var \App\Permissions\TeamPermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId($gym);

        $this->assertSame($gym->id, $registrar->getPermissionsTeamId());
        $this->assertSame("spatie.permission.cache.gym.{$gym->id}", $registrar->cacheKey);
    }
}
