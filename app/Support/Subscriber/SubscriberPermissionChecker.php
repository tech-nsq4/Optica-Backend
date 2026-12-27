<?php

namespace App\Support\Subscriber;

use App\Models\User;

class SubscriberPermissionChecker
{
    public function allows(User $user, string $permission): bool
    {
        if ($user->role_id === null) {
            return (bool) config('subscriber_permissions.allow_missing_role', false);
        }

        $overrides = $user->relationLoaded('permissionOverrides')
            ? $user->permissionOverrides
            : $user->permissionOverrides()->get();

        foreach ($overrides as $override) {
            if ($override->permission !== $permission) {
                continue;
            }

            return $override->effect === 'allow';
        }

        $role = $user->relationLoaded('role')
            ? $user->role
            : $user->role()->first();

        if ($role === null) {
            return (bool) config('subscriber_permissions.allow_missing_role', false);
        }

        if ($role->isOwner()) {
            return true;
        }

        $permissions = $role->permissions;

        if ($permissions === '*' || $permissions === ['*']) {
            return true;
        }

        return in_array($permission, array_values((array) $permissions), true);
    }

    /**
     * Effective permission keys for API/UI (role + overrides).
     * Owners and wildcard roles return ['*'].
     *
     * @return list<string>
     */
    public function effectivePermissions(User $user): array
    {
        if ($user->role_id === null) {
            return config('subscriber_permissions.allow_missing_role', false)
                ? ['*']
                : [];
        }

        $role = $user->relationLoaded('role')
            ? $user->role
            : $user->role()->first();

        if ($role === null) {
            return config('subscriber_permissions.allow_missing_role', false)
                ? ['*']
                : [];
        }

        $rolePermissions = $role->permissions;
        $isWildcard = $role->isOwner()
            || $rolePermissions === '*'
            || $rolePermissions === ['*'];

        $permissions = $isWildcard
            ? ['*']
            : array_values(array_unique(array_map('strval', (array) $rolePermissions)));

        $overrides = $user->relationLoaded('permissionOverrides')
            ? $user->permissionOverrides
            : $user->permissionOverrides()->get();

        foreach ($overrides as $override) {
            $key = (string) $override->permission;

            if ($override->effect === 'deny') {
                if ($permissions === ['*']) {
                    $permissions = $this->allPermissionKeys();
                }
                $permissions = array_values(array_filter(
                    $permissions,
                    fn (string $permission): bool => $permission !== $key,
                ));

                continue;
            }

            if ($override->effect === 'allow' && $permissions !== ['*'] && ! in_array($key, $permissions, true)) {
                $permissions[] = $key;
            }
        }

        sort($permissions);

        return array_values($permissions);
    }

    /**
     * @return list<string>
     */
    private function allPermissionKeys(): array
    {
        $keys = [];

        foreach ((array) config('subscriber_permissions.groups', []) as $group) {
            foreach ((array) ($group['permissions'] ?? []) as $permission) {
                if (isset($permission['key'])) {
                    $keys[] = (string) $permission['key'];
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
