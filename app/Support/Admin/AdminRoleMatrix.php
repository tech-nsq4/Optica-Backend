<?php

namespace App\Support\Admin;

use App\Enums\Admin\AdminPermission;
use App\Enums\Admin\AdminPermissionGrant;
use App\Enums\Admin\AdminRole;

class AdminRoleMatrix
{
    /**
     * @return array{
     *     roles: list<array{key: string, label: string, protected: bool}>,
     *     permissions: list<array{key: string, label: string, grants: array<string, string>}>
     * }
     */
    public function matrix(): array
    {
        return [
            'roles' => collect(AdminRole::cases())
                ->map(fn (AdminRole $role): array => [
                    'key' => $role->value,
                    'label' => $role->label(),
                    'protected' => $role->isProtected(),
                ])
                ->values()
                ->all(),
            'permissions' => collect(AdminPermission::cases())
                ->map(fn (AdminPermission $permission): array => [
                    'key' => $permission->value,
                    'label' => $permission->label(),
                    'grants' => collect(AdminRole::cases())
                        ->mapWithKeys(fn (AdminRole $role): array => [
                            $role->value => $this->grant($role, $permission)->value,
                        ])
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    public function grant(AdminRole $role, AdminPermission $permission): AdminPermissionGrant
    {
        return $this->grants()[$permission->value][$role->value] ?? AdminPermissionGrant::Deny;
    }

    public function roleCan(AdminRole $role, AdminPermission $permission, bool $write = false): bool
    {
        $grant = $this->grant($role, $permission);

        return $write ? $grant->allowsWrite() : $grant->allowsAccess();
    }

    /**
     * @return array<string, array<string, AdminPermissionGrant>>
     */
    private function grants(): array
    {
        $a = AdminPermissionGrant::Allow;
        $d = AdminPermissionGrant::Deny;
        $r = AdminPermissionGrant::Read;
        $o = AdminPermissionGrant::OwnerApproval;

        return [
            AdminPermission::DashboardView->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $a,
                AdminRole::Finance->value => $a,
                AdminRole::DeveloperReadonly->value => $a,
            ],
            AdminPermission::SubscribersView->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $a,
                AdminRole::Finance->value => $a,
                AdminRole::DeveloperReadonly->value => $a,
            ],
            AdminPermission::SubscribersManage->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $d,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::SubscribersImpersonateRead->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $a,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::SubscribersImpersonateFull->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $o,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::SubscribersManageStatus->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $d,
                AdminRole::Finance->value => $a,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::BillingManage->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $d,
                AdminRole::Finance->value => $a,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::PlansManage->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $d,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::SupportView->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $a,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $r,
            ],
            AdminPermission::SupportManage->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $a,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::SettingsManage->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $d,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
            AdminPermission::HealthView->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $a,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $a,
            ],
            AdminPermission::TeamManage->value => [
                AdminRole::PlatformOwner->value => $a,
                AdminRole::Support->value => $d,
                AdminRole::Finance->value => $d,
                AdminRole::DeveloperReadonly->value => $d,
            ],
        ];
    }
}
