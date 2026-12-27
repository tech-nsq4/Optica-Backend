<?php

namespace App\Enums\Admin;

enum AdminRole: string
{
    case PlatformOwner = 'platform_owner';
    case Support = 'support';
    case Finance = 'finance';
    case DeveloperReadonly = 'developer_readonly';

    public function label(): string
    {
        return match ($this) {
            self::PlatformOwner => 'Platform owner',
            self::Support => 'Support',
            self::Finance => 'Finance',
            self::DeveloperReadonly => 'Developer (read-only)',
        };
    }

    public function isProtected(): bool
    {
        return $this === self::PlatformOwner;
    }

    /**
     * Roles that can be assigned when inviting a team member.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [
            self::Support,
            self::Finance,
            self::DeveloperReadonly,
        ];
    }
}
