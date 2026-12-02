<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DefaultRole: string implements HasLabel
{
    case SUPER_ADMIN = 'super_admin';
    case ADMIN = 'admin';
    case GYM_OWNER = 'gym_owner';
    case MANAGER = 'manager';
    case RECEPTIONIST = 'receptionist';
    case TRAINER = 'trainer';
    case GYM_MEMBER = 'gym_member';

    public function getLabel(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::ADMIN => 'Admin',
            self::GYM_OWNER => 'Gym Owner',
            self::RECEPTIONIST => 'Receptionist',
            self::MANAGER => 'Manager',
            self::TRAINER => 'Trainer',
            self::GYM_MEMBER => 'Member',
        };
    }

    /**
     * Check if the role is tenant-specific (scoped to a gym).
     */
    public function isTenantRole(): bool
    {
        return in_array($this, [
            self::GYM_OWNER,
            self::MANAGER,
            self::RECEPTIONIST,
            self::TRAINER,
            self::GYM_MEMBER,
        ]);
    }

    /**
     * Get all tenant-specific roles.
     *
     * @return array<int, self>
     */
    public static function tenantRoles(): array
    {
        return [
            self::GYM_OWNER,
            self::MANAGER,
            self::RECEPTIONIST,
            self::TRAINER,
            self::GYM_MEMBER,
        ];
    }

    /**
     * Get all global roles.
     *
     * @return array<int, self>
     */
    public static function globalRoles(): array
    {
        return [
            self::SUPER_ADMIN,
            // self::GYM_OWNER,
        ];
    }

    /**
     * The canonical staff roles for #382: one attendance history per person in
     * this priority order (managers, then receptionists, then trainers).
     *
     * @return array<int, self>
     */
    public static function staffRoles(): array
    {
        return [self::MANAGER, self::RECEPTIONIST, self::TRAINER];
    }

    /**
     * @return array<int, string>
     */
    public static function staffRoleValues(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::staffRoles());
    }

    /**
     * Roles excluded from staff attendance and staff credentials by #382.
     *
     * @return array<int, self>
     */
    public static function elevatedRoles(): array
    {
        return [self::SUPER_ADMIN, self::ADMIN, self::GYM_OWNER];
    }

    /**
     * @return array<int, string>
     */
    public static function elevatedRoleValues(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::elevatedRoles());
    }

    public function isStaffRole(): bool
    {
        return in_array($this, self::staffRoles(), true);
    }

    /**
     * Get Owner Roles
     *
     * @return array<int, self>
     */
    public static function getOwnersRoles(): array
    {
        return [
            self::MANAGER,
            self::RECEPTIONIST,
            self::TRAINER,
            self::GYM_MEMBER,
        ];
    }

    /**
     * @return array<int, self>
     */
    public static function getAdminAndOwnerRoles(): array
    {
        return [
            self::SUPER_ADMIN,
            self::ADMIN,
            self::GYM_OWNER,
        ];
    }
}
