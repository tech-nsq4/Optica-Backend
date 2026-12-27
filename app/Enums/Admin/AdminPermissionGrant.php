<?php

namespace App\Enums\Admin;

enum AdminPermissionGrant: string
{
    case Allow = 'allow';
    case Deny = 'deny';
    case Read = 'read';
    case OwnerApproval = 'owner_approval';

    public function allowsAccess(): bool
    {
        return $this !== self::Deny;
    }

    public function allowsWrite(): bool
    {
        return $this === self::Allow || $this === self::OwnerApproval;
    }
}
