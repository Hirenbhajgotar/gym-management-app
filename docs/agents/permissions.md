# Filament permissions navigation

Read this when adding a Filament page/resource or a permission-gated action and the surface is hidden, returns 403, or a permission name is unclear.

## Permission slugs

- **Pages**: `BasePage::canAccess()` checks `page_<slug>`, where `<slug>` is the page class name with `Page` removed and snake-cased (`StaffAttendanceReports` → `page_staff_attendance_reports`). Owner/admin/super-admin pass through `DefaultRole::elevatedRoleValues()`.
- **Resources**: `BaseResource::getPermissionSlug()` reads the policy's `$tableName` first, then falls back to the model class name. `ManagerResource` and `ReceptionistResource` therefore use `user` (`view_any_user`), not `view_any_manager`/`view_any_receptionist`. `StaffAttendanceSummaryPolicy` uses `staff_attendance` (`view_any_staff_attendance`, `export_staff_attendance`).
- **Actions**: derived from the resource slug, e.g. `create_staff_attendance`, `update_staff_attendance`, `export_staff_attendance`.

## Creating permissions

Two supported paths:

1. **Migration (preferred for shipped features)**: create the `Permission` rows and grant them to the declared roles with `DB::table('role_has_permissions')->insertOrIgnore(...)`, then flush the permission cache. See `database/migrations/2026_11_30_000000_create_staff_attendance_report_permissions.php`.
2. **`php artisan permissions:sync`**: discovers permissions from Filament classes and applies `defaultRolePermissions()`.

Fresh installs run migrations before seeders, so a migration may create permissions with no grants; `permissions:sync` is still required there. This is expected and fail-closed.

## Gotchas

- Tenant roles are gym-scoped (Spatie teams keyed by `gym_id`). In migrations, query `roles.gym_id` directly; do not call `setPermissionsTeamId()`, which mutates process-global state.
- Elevated roles (owner/admin/super-admin) are fail-open on most surfaces; verify a manager/receptionist separately when testing visibility.
- When a new page is hidden, check in order: permission row exists → role has the permission → role is gym-scoped to the current tenant → action uses the correct slug.
