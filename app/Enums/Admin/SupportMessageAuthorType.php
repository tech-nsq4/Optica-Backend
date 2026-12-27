<?php

namespace App\Enums\Admin;

enum SupportMessageAuthorType: string
{
    case TenantUser = 'tenant_user';
    case PlatformUser = 'platform_user';
}
