<?php

declare(strict_types=1);

use App\Enums\DefaultRole;
use App\Filament\Admin\Resources\BroadcastSeriesResource;
use App\Models\Permission;
use App\Permissions\TeamPermissionRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Create and grant the abilities that gate the tenant-scoped broadcast-series
 * resource. Without this migration an upgrade hides the resource from gym
 * administrators until an operator runs `permissions:sync`.
 *
 * Roles are gym-scoped in Spatie teams. In a migration the team id must never
 * be mutated process-globally, so rows are queried by gym_id / NULL directly.
 */
return new class() extends Migration
{
    private const GUARD = 'web';

    private const CATEGORY = 'communication';

    /**
     * Permission name => display name.
     *
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'view_any_broadcast_series' => 'View Any Broadcast Series',
        'view_broadcast_series' => 'View Broadcast Series',
        'update_broadcast_series' => 'Update Broadcast Series',
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name => $displayName) {
            $this->ensurePermission($name, $displayName);
        }

        /** @var array<int, int> $permissionIds */
        $permissionIds = Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', array_keys(self::PERMISSIONS))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $this->grant($permissionIds);
        $this->flushPermissionCache();
    }

    public function down(): void
    {
        $names = array_keys(self::PERMISSIONS);

        /** @var array<int, int> $permissionIds */
        $permissionIds = Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', $names)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if ($permissionIds !== []) {
            DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }

        Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', $names)
            ->delete();

        $this->flushPermissionCache();
    }

    private function ensurePermission(string $name, string $displayName): Permission
    {
        $attributes = [
            'display_name' => $displayName,
            'description' => 'Can ' . $displayName,
            'category' => self::CATEGORY,
        ];

        /** @var Permission $permission */
        $permission = Permission::query()->firstOrCreate(
            ['name' => $name, 'guard_name' => self::GUARD],
            $attributes,
        );

        foreach ($attributes as $column => $value) {
            if (blank($permission->{$column})) {
                $permission->forceFill([$column => $value]);
            }
        }

        if ($permission->isDirty()) {
            $permission->save();
        }

        return $permission;
    }

    /**
     * Administrators receive every series ability. Staff roles that the
     * resource declares as viewers receive the two read abilities only — they
     * must never be able to pause, resume, cancel or reschedule a campaign.
     *
     * @param  array<int, int>  $permissionIds
     */
    private function grant(array $permissionIds): void
    {
        $rows = [];

        $adminRoleIds = $this->roleIds(
            [DefaultRole::SUPER_ADMIN->value, DefaultRole::ADMIN->value],
            [DefaultRole::GYM_OWNER->value],
        );

        foreach ($adminRoleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $rows[] = [
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ];
            }
        }

        /** @var array<int, int> $viewPermissionIds */
        $viewPermissionIds = Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', ['view_any_broadcast_series', 'view_broadcast_series'])
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        foreach ($this->roleIds([], $this->viewerRoleNames()) as $roleId) {
            foreach ($viewPermissionIds as $permissionId) {
                $rows[] = [
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ];
            }
        }

        if ($rows !== []) {
            DB::table('role_has_permissions')->insertOrIgnore($rows);
        }
    }

    /**
     * @param  array<int, string>  $globalNames
     * @param  array<int, string>  $tenantNames
     * @return array<int, int>
     */
    private function roleIds(array $globalNames, array $tenantNames): array
    {
        /** @var array<int, int> $ids */
        $ids = Role::query()
            ->where('guard_name', self::GUARD)
            ->where(function ($query) use ($globalNames, $tenantNames): void {
                $query->where(fn ($roles) => $roles
                    ->whereIn('name', $globalNames)
                    ->whereNull('gym_id'));

                $query->orWhere(fn ($roles) => $roles
                    ->whereIn('name', $tenantNames)
                    ->whereNotNull('gym_id'));
            })
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    /**
     * Read-only role names come from the resource's own declaration so the
     * migration and `permissions:sync` cannot drift apart.
     *
     * @return array<int, string>
     */
    private function viewerRoleNames(): array
    {
        $names = [];

        foreach ((new BroadcastSeriesResource())->defaultRolePermissions() as $roleName => $actions) {
            if (in_array('view', $actions, true) || in_array('view_any', $actions, true)) {
                $names[] = $roleName;
            }
        }

        return array_values(array_unique($names));
    }

    private function flushPermissionCache(): void
    {
        /** @var TeamPermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->forgetAllCachedPermissions();
    }
};
