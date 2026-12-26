<?php

declare(strict_types=1);

use App\Enums\DefaultRole;
use App\Filament\Admin\Pages\WhatsApp\MessageActivity;
use App\Models\Permission;
use App\Permissions\TeamPermissionRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Create and grant the read-only Message Activity page permission. Without
 * this migration an upgrade hides the page from tenant staff until an operator
 * manually runs `permissions:sync`.
 *
 * Roles are gym-scoped in Spatie teams. A migration must not call
 * setPermissionsTeamId(), which mutates process-global state, so role rows are
 * queried directly by gym_id / NULL.
 */
return new class() extends Migration
{
    private const GUARD = 'web';

    private const CATEGORY = 'communication';

    /**
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'page_message_activity' => 'Message Activity Page',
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
     * @param  array<int, int>  $permissionIds
     */
    private function grant(array $permissionIds): void
    {
        $rows = [];

        foreach ($this->targetRoleIds() as $roleId) {
            foreach ($permissionIds as $permissionId) {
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
     * @return array<int, int>
     */
    private function targetRoleIds(): array
    {
        $names = [];

        foreach ((new MessageActivity())->defaultRolePermissions() as $roleName => $actions) {
            if (in_array('page', $actions, true)) {
                $names[] = $roleName;
            }
        }

        $names[] = DefaultRole::GYM_OWNER->value;
        $names = array_values(array_unique($names));

        /** @var array<int, int> $roleIds */
        $roleIds = Role::query()
            ->where('guard_name', self::GUARD)
            ->where(function ($query) use ($names): void {
                $query->where(fn ($roles) => $roles
                    ->where('name', DefaultRole::SUPER_ADMIN->value)
                    ->whereNull('gym_id'));

                $query->orWhere(fn ($roles) => $roles
                    ->whereIn('name', $names)
                    ->whereNotNull('gym_id'));
            })
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return $roleIds;
    }

    private function flushPermissionCache(): void
    {
        /** @var TeamPermissionRegistrar $registrar */
        $registrar = resolve(PermissionRegistrar::class);
        $registrar->forgetAllCachedPermissions();
    }
};
