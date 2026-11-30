<?php

declare(strict_types=1);

use App\Enums\DefaultRole;
use App\Filament\Admin\Clusters\Reports\Pages\StaffAttendanceReports;
use App\Models\Permission;
use App\Permissions\TeamPermissionRegistrar;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Create and grant the permissions that gate the staff attendance report page
 * and its CSV/PDF export actions. Without this migration an upgrade leaves the
 * new page hidden and the export actions invisible until an operator manually
 * runs `permissions:sync`.
 */
return new class() extends Migration
{
    private const GUARD = 'web';

    private const CATEGORY = 'attendance';

    /**
     * Permission name => display name.
     *
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'page_staff_attendance_reports' => 'Staff Attendance Reports Page',
        'export_staff_attendance' => 'Export Staff Attendance',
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
        Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', array_keys(self::PERMISSIONS))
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
     * Page visibility is declared by the page; export visibility is declared by
     * the report class. Both lists are read from source rather than copied here.
     *
     * @return array<int, int>
     */
    private function targetRoleIds(): array
    {
        $pagePermissions = (new StaffAttendanceReports())->defaultRolePermissions();
        $exportRoles = [
            DefaultRole::MANAGER->value,
            DefaultRole::GYM_OWNER->value,
            DefaultRole::ADMIN->value,
            DefaultRole::SUPER_ADMIN->value,
        ];

        $pageRoles = [];
        foreach ($pagePermissions as $roleName => $actions) {
            if (in_array('page', $actions, true)) {
                $pageRoles[] = $roleName;
            }
        }

        $names = array_values(array_unique([
            ...$pageRoles,
            ...$exportRoles,
            DefaultRole::GYM_OWNER->value,
        ]));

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
