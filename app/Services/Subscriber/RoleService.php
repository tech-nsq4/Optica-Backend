<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Role;
use App\Models\Subscriber\RoleLimit;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function ensureDefaults(Subscriber $subscriber): void
    {
        $allKeys = $this->allPermissionKeys();

        foreach ((array) config('subscriber_permissions.defaults', []) as $key => $definition) {
            /** @var array{name: string, description: string, permissions: list<string>|'*', limits: array{max_discount_pct: int, max_return_amount: int, invoice_days: int}} $definition */
            $permissions = $definition['permissions'] === '*'
                ? $allKeys
                : array_values(array_intersect($definition['permissions'], $allKeys));

            $role = Role::query()->firstOrCreate(
                [
                    'subscriber_id' => $subscriber->id,
                    'key' => $key,
                ],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_system' => true,
                    'permissions' => $permissions,
                ],
            );

            if ($definition['permissions'] === '*') {
                $role->forceFill([
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_system' => true,
                    'permissions' => $allKeys,
                ])->save();
            }

            RoleLimit::query()->firstOrCreate(
                ['role_id' => $role->id],
                [
                    'max_discount_pct' => (int) $definition['limits']['max_discount_pct'],
                    'max_return_amount' => (int) $definition['limits']['max_return_amount'],
                    'invoice_days' => (int) $definition['limits']['invoice_days'],
                ],
            );
        }

        $this->assignOwnerRoleIfMissing($subscriber);
    }

    /**
     * Repair shops seeded before roles existed, or owners created without role_id.
     */
    public function ensureUserAccess(User $user): void
    {
        if ($user->subscriber_id === null) {
            return;
        }

        $subscriber = $user->relationLoaded('subscriber')
            ? $user->subscriber
            : $user->subscriber()->first();

        if ($subscriber === null) {
            return;
        }

        $this->ensureDefaults($subscriber);

        if ($user->role_id === null) {
            $user->refresh();
            $user->unsetRelation('role');
        }
    }

    private function assignOwnerRoleIfMissing(Subscriber $subscriber): void
    {
        $ownerRoleId = Role::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', 'owner')
            ->value('id');

        if ($ownerRoleId === null) {
            return;
        }

        $query = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereNull('role_id');

        if (filled($subscriber->owner_phone)) {
            $query->where(function ($builder) use ($subscriber): void {
                $builder
                    ->where('phone', $subscriber->owner_phone)
                    ->orWhere('title', 'Owner');
            });
        } else {
            $query->where('title', 'Owner');
        }

        $query->update(['role_id' => $ownerRoleId]);
    }

    /**
     * @return array{roles: Collection<int, Role>, catalogue: list<array<string, mixed>>}
     */
    public function list(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $roles = Role::query()
            ->with(['limits'])
            ->withCount('users')
            ->where('subscriber_id', $subscriber->id)
            ->orderByRaw('case when `key` = ? then 0 else 1 end', ['owner'])
            ->orderBy('name')
            ->get();

        return [
            'roles' => $roles,
            'catalogue' => $this->catalogue(),
        ];
    }

    /**
     * @param  array{
     *     name: string,
     *     description?: string|null,
     *     copy_from?: string|null,
     *     permissions?: list<string>|null,
     *     limits?: array{max_discount_pct?: int, max_return_amount?: int, invoice_days?: int}|null
     * }  $data
     */
    public function create(User $user, array $data): Role
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $permissions = $this->resolveCreatePermissions($subscriber, $data);
        $this->assertKnownPermissions($permissions);

        return DB::transaction(function () use ($subscriber, $data, $permissions): Role {
            $role = Role::query()->create([
                'subscriber_id' => $subscriber->id,
                'key' => null,
                'name' => (string) $data['name'],
                'description' => filled($data['description'] ?? null) ? (string) $data['description'] : null,
                'is_system' => false,
                'permissions' => $permissions,
            ]);

            $limits = $data['limits'] ?? [];
            RoleLimit::query()->create([
                'role_id' => $role->id,
                'max_discount_pct' => (int) ($limits['max_discount_pct'] ?? 0),
                'max_return_amount' => (int) ($limits['max_return_amount'] ?? 0),
                'invoice_days' => (int) ($limits['invoice_days'] ?? 0),
            ]);

            return $role->load(['limits'])->loadCount('users');
        });
    }

    /**
     * @param  array{
     *     name?: string,
     *     description?: string|null,
     *     permissions?: list<string>,
     *     limits?: array{max_discount_pct?: int, max_return_amount?: int, invoice_days?: int}
     * }  $data
     */
    public function update(User $user, Role $role, array $data): Role
    {
        $role = $this->findForSubscriber($user, $role);

        if ($role->isOwner()) {
            throw ValidationException::withMessages([
                'role' => ['Owner role cannot be modified.'],
            ]);
        }

        if (array_key_exists('permissions', $data)) {
            $this->assertKnownPermissions(array_values($data['permissions']));
        }

        return DB::transaction(function () use ($role, $data): Role {
            if (array_key_exists('name', $data)) {
                $role->name = (string) $data['name'];
            }
            if (array_key_exists('description', $data)) {
                $role->description = filled($data['description']) ? (string) $data['description'] : null;
            }
            if (array_key_exists('permissions', $data)) {
                $role->permissions = array_values($data['permissions']);
            }
            $role->save();

            if (array_key_exists('limits', $data) && is_array($data['limits'])) {
                $limits = $role->limits()->firstOrCreate(['role_id' => $role->id]);
                $limits->fill([
                    'max_discount_pct' => (int) ($data['limits']['max_discount_pct'] ?? $limits->max_discount_pct),
                    'max_return_amount' => (int) ($data['limits']['max_return_amount'] ?? $limits->max_return_amount),
                    'invoice_days' => (int) ($data['limits']['invoice_days'] ?? $limits->invoice_days),
                ])->save();
            }

            return $role->fresh(['limits'])->loadCount('users');
        });
    }

    public function delete(User $user, Role $role): void
    {
        $role = $this->findForSubscriber($user, $role);

        if ($role->is_system || $role->isOwner()) {
            throw ValidationException::withMessages([
                'role' => ['System roles cannot be deleted.'],
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => ['Cannot delete a role that has assigned employees.'],
            ]);
        }

        $role->delete();
    }

    public function findForSubscriber(User $user, Role $role): Role
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $role->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        return $role->load(['limits'])->loadCount('users');
    }

    public function findByKey(Subscriber $subscriber, string $key): ?Role
    {
        $this->ensureDefaults($subscriber);

        return Role::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', $key)
            ->first();
    }

    /**
     * @return list<string>
     */
    public function allPermissionKeys(): array
    {
        $keys = [];
        foreach ((array) config('subscriber_permissions.groups', []) as $group) {
            foreach ((array) ($group['permissions'] ?? []) as $permission) {
                $keys[] = (string) $permission['key'];
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function catalogue(): array
    {
        return array_values((array) config('subscriber_permissions.groups', []));
    }

    /**
     * @param  array{copy_from?: string|null, permissions?: list<string>|null}  $data
     * @return list<string>
     */
    private function resolveCreatePermissions(Subscriber $subscriber, array $data): array
    {
        if (array_key_exists('permissions', $data) && is_array($data['permissions'])) {
            return array_values($data['permissions']);
        }

        $copyFrom = filled($data['copy_from'] ?? null) ? (string) $data['copy_from'] : null;
        if ($copyFrom === null) {
            return [];
        }

        $source = $this->findByKey($subscriber, $copyFrom);
        if ($source === null) {
            throw ValidationException::withMessages([
                'copy_from' => ['Source role not found.'],
            ]);
        }

        return array_values((array) $source->permissions);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function assertKnownPermissions(array $permissions): void
    {
        $known = $this->allPermissionKeys();
        $unknown = array_values(array_diff($permissions, $known));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'permissions' => ['Unknown permissions: '.implode(', ', $unknown)],
            ]);
        }
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
