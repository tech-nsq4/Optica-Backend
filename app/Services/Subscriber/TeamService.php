<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\UserPermissionOverride;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeamService
{
    public function __construct(private RoleService $roleService) {}

    /**
     * @param  array{
     *     q?: string|null,
     *     branch_id?: int|null,
     *     role_id?: int|null,
     *     status?: string|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, User>,
     *     usage: array{used: int, limit: int|null}
     * }
     */
    public function list(User $actor, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($actor);
        $this->roleService->ensureDefaults($subscriber);

        $query = User::query()
            ->with(['role.limits', 'branches', 'defaultBranch', 'permissionOverrides'])
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('is_active')
            ->orderBy('name');

        $this->applyManagerVisibility($query, $actor);
        $this->applyFilters($query, $filters);

        /** @var LengthAwarePaginator<int, User> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 50));

        return [
            'paginator' => $paginator,
            'usage' => $this->usage($subscriber),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): User
    {
        $subscriber = $this->subscriberOrFail($actor);
        $this->roleService->ensureDefaults($subscriber);
        $this->assertWithinUserLimit($subscriber);

        $role = $this->roleOrFail($subscriber, (int) $data['role_id']);
        if ($role->isOwner()) {
            throw ValidationException::withMessages([
                'role_id' => ['Cannot assign the owner role to a new employee.'],
            ]);
        }

        $phone = $this->uniquePhone($subscriber, (string) $data['phone']);
        $username = $this->uniqueUsername($subscriber, $data['username'] ?? null);
        [$allBranches, $branchIds, $defaultBranchId] = $this->resolveBranchScope($subscriber, $data);
        $this->assertCanGrantAllBranches($actor, $allBranches);

        return DB::transaction(function () use ($actor, $subscriber, $role, $phone, $username, $allBranches, $branchIds, $defaultBranchId, $data): User {
            $user = User::query()->create([
                'subscriber_id' => $subscriber->id,
                'name' => (string) $data['name'],
                'phone' => $phone,
                'username' => $username,
                'email' => filled($data['email'] ?? null) ? (string) $data['email'] : null,
                'password' => (string) $data['password'],
                'role_id' => $role->id,
                'all_branches' => $allBranches,
                'is_system_admin' => (bool) ($data['is_system_admin'] ?? false),
                'commission_rate' => (float) ($data['commission_rate'] ?? 0),
                'salary' => (int) ($data['salary'] ?? 0),
                'default_branch_id' => $defaultBranchId,
                'title' => filled($data['title'] ?? null) ? (string) $data['title'] : null,
                'employee_no' => filled($data['employee_no'] ?? null) ? (string) $data['employee_no'] : null,
                'national_id' => filled($data['national_id'] ?? null) ? (string) $data['national_id'] : null,
                'must_change_password' => (bool) ($data['must_change_password'] ?? true),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'login_hours' => $data['login_hours'] ?? null,
            ]);

            $this->syncBranches($user, $allBranches, $branchIds);
            $this->syncOverrides($user, $data['overrides'] ?? []);

            return $this->findForSubscriber($actor, $user->fresh() ?? $user);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $member, array $data): User
    {
        $member = $this->findForSubscriber($actor, $member);
        $this->assertNotProtectedOwnerMutation($member, $data);
        $subscriber = $this->subscriberOrFail($actor);

        return DB::transaction(function () use ($actor, $subscriber, $member, $data): User {
            if (array_key_exists('phone', $data)) {
                $member->phone = $this->uniquePhone($subscriber, (string) $data['phone'], $member->id);
            }

            if (array_key_exists('username', $data)) {
                $member->username = $this->uniqueUsername($subscriber, $data['username'], $member->id);
            }

            if (array_key_exists('role_id', $data)) {
                $role = $this->roleOrFail($subscriber, (int) $data['role_id']);
                if ($role->isOwner() && ! $this->isOwner($member)) {
                    throw ValidationException::withMessages([
                        'role_id' => ['Cannot assign the owner role.'],
                    ]);
                }
                $member->role_id = $role->id;
            }

            if (array_key_exists('name', $data)) {
                $member->name = (string) $data['name'];
            }
            if (array_key_exists('email', $data)) {
                $member->email = filled($data['email']) ? (string) $data['email'] : null;
            }
            if (array_key_exists('title', $data)) {
                $member->title = filled($data['title']) ? (string) $data['title'] : null;
            }
            if (array_key_exists('employee_no', $data)) {
                $member->employee_no = filled($data['employee_no']) ? (string) $data['employee_no'] : null;
            }
            if (array_key_exists('national_id', $data)) {
                $member->national_id = filled($data['national_id']) ? (string) $data['national_id'] : null;
            }
            if (array_key_exists('is_active', $data) && ! $this->isOwner($member)) {
                $member->is_active = (bool) $data['is_active'];
            }
            if (array_key_exists('login_hours', $data)) {
                $member->login_hours = $data['login_hours'];
            }
            if (array_key_exists('must_change_password', $data)) {
                $member->must_change_password = (bool) $data['must_change_password'];
            }
            if (array_key_exists('is_system_admin', $data)) {
                $member->is_system_admin = (bool) $data['is_system_admin'];
            }
            if (array_key_exists('commission_rate', $data)) {
                $member->commission_rate = (float) ($data['commission_rate'] ?? 0);
            }
            if (array_key_exists('salary', $data)) {
                $member->salary = (int) ($data['salary'] ?? 0);
            }

            if (array_key_exists('branch_scope', $data) || array_key_exists('branch_ids', $data) || array_key_exists('all_branches', $data)) {
                [$allBranches, $branchIds, $defaultBranchId] = $this->resolveBranchScope($subscriber, array_merge([
                    'branch_scope' => $member->all_branches ? 'all' : 'some',
                    'branch_ids' => $member->branches()->pluck('branches.id')->all(),
                    'default_branch_id' => $member->default_branch_id,
                ], $data));
                $this->assertCanGrantAllBranches($actor, $allBranches && ! $member->all_branches);
                $member->all_branches = $allBranches;
                $member->default_branch_id = $defaultBranchId;
                $member->save();
                $this->syncBranches($member, $allBranches, $branchIds);
            } else {
                $member->save();
            }

            if (array_key_exists('overrides', $data)) {
                $this->syncOverrides($member, $data['overrides'] ?? []);
            }

            return $this->findForSubscriber($actor, $member->fresh());
        });
    }

    /**
     * @param  array{password: string, must_change?: bool, logout_all?: bool}  $data
     */
    public function resetPassword(User $actor, User $member, array $data): User
    {
        $member = $this->findForSubscriber($actor, $member);

        $member->forceFill([
            'password' => (string) $data['password'],
            'must_change_password' => (bool) ($data['must_change'] ?? true),
        ])->save();

        if ((bool) ($data['logout_all'] ?? true)) {
            $member->tokens()->delete();
        }

        return $this->findForSubscriber($actor, $member);
    }

    public function logoutAll(User $actor, User $member): User
    {
        $member = $this->findForSubscriber($actor, $member);
        $member->tokens()->delete();

        return $member;
    }

    public function suspend(User $actor, User $member): User
    {
        $member = $this->findForSubscriber($actor, $member);

        if ($this->isOwner($member)) {
            throw ValidationException::withMessages([
                'user' => ['Owner account cannot be suspended.'],
            ]);
        }

        $member->forceFill(['is_active' => false])->save();
        $member->tokens()->delete();

        return $this->findForSubscriber($actor, $member);
    }

    public function activate(User $actor, User $member): User
    {
        $member = $this->findForSubscriber($actor, $member);
        $member->forceFill(['is_active' => true])->save();

        return $this->findForSubscriber($actor, $member);
    }

    public function findForSubscriber(User $actor, User $member): User
    {
        $subscriber = $this->subscriberOrFail($actor);

        if ((int) $member->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        $this->assertCanViewMember($actor, $member);

        return $member->load(['role.limits', 'branches', 'defaultBranch', 'permissionOverrides']);
    }

    /**
     * @return array{used: int, limit: int|null}
     */
    public function usage(Subscriber $subscriber): array
    {
        $used = User::query()->where('subscriber_id', $subscriber->id)->count();
        $limit = $subscriber->subscription?->plan?->user_limit;

        return [
            'used' => $used,
            'limit' => $limit !== null ? (int) $limit : null,
        ];
    }

    private function assertWithinUserLimit(Subscriber $subscriber): void
    {
        $usage = $this->usage($subscriber);
        if ($usage['limit'] !== null && $usage['used'] >= $usage['limit']) {
            throw ValidationException::withMessages([
                'user_limit' => ['Plan user limit reached. Upgrade to add more employees.'],
            ]);
        }
    }

    /**
     * @param  Builder<User>  $query
     */
    private function applyManagerVisibility(Builder $query, User $actor): void
    {
        if ($actor->all_branches || $this->isOwner($actor)) {
            return;
        }

        $branchIds = $actor->visibleBranchIds() ?? [];

        $query->where(function (Builder $builder) use ($branchIds): void {
            $builder->whereIn('default_branch_id', $branchIds)
                ->orWhereHas('branches', fn (Builder $q) => $q->whereIn('branches.id', $branchIds));
        })->whereDoesntHave('role', fn (Builder $q) => $q->where('key', 'owner'));
    }

    /**
     * @param  Builder<User>  $query
     * @param  array{q?: string|null, branch_id?: int|null, role_id?: int|null, status?: string|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $phone = PhoneNormalizer::saudiMobile($q);
            $query->where(function (Builder $builder) use ($q, $phone): void {
                $builder->where('name', 'like', '%'.$q.'%');
                if ($phone !== null) {
                    $builder->orWhere('phone', 'like', '%'.$phone.'%');
                }
            });
        }

        if (filled($filters['role_id'] ?? null)) {
            $query->where('role_id', (int) $filters['role_id']);
        }

        if (($filters['status'] ?? null) === 'active') {
            $query->where('is_active', true);
        } elseif (($filters['status'] ?? null) === 'suspended') {
            $query->where('is_active', false);
        }

        if (filled($filters['branch_id'] ?? null)) {
            $branchId = (int) $filters['branch_id'];
            $query->where(function (Builder $builder) use ($branchId): void {
                $builder->where('all_branches', true)
                    ->orWhere('default_branch_id', $branchId)
                    ->orWhereHas('branches', fn (Builder $q) => $q->where('branches.id', $branchId));
            });
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: list<int>, 2: int|null}
     */
    private function resolveBranchScope(Subscriber $subscriber, array $data): array
    {
        $allBranches = array_key_exists('all_branches', $data) && $data['all_branches'] !== null
            ? (bool) $data['all_branches']
            : ($data['branch_scope'] ?? 'some') === 'all';

        if ($allBranches) {
            $default = filled($data['default_branch_id'] ?? null)
                ? (int) $data['default_branch_id']
                : null;

            if ($default !== null) {
                $this->assertBranchOwned($subscriber, $default);
            }

            return [true, [], $default];
        }

        $branchIds = array_values(array_unique(array_map('intval', $data['branch_ids'] ?? [])));
        if ($branchIds === []) {
            throw ValidationException::withMessages([
                'branch_ids' => ['Select at least one branch.'],
            ]);
        }

        foreach ($branchIds as $branchId) {
            $this->assertBranchOwned($subscriber, $branchId);
        }

        $default = (int) ($data['default_branch_id'] ?? $branchIds[0]);
        if (! in_array($default, $branchIds, true)) {
            throw ValidationException::withMessages([
                'default_branch_id' => ['Default branch must be one of the selected branches.'],
            ]);
        }

        return [false, $branchIds, $default];
    }

    /**
     * @param  list<int>  $branchIds
     */
    private function syncBranches(User $user, bool $allBranches, array $branchIds): void
    {
        if ($allBranches) {
            $user->branches()->sync([]);

            return;
        }

        $user->branches()->sync($branchIds);
    }

    /**
     * @param  list<array{permission: string, effect: string}>  $overrides
     */
    private function syncOverrides(User $user, array $overrides): void
    {
        UserPermissionOverride::query()->where('user_id', $user->id)->delete();

        $known = $this->roleService->allPermissionKeys();

        foreach ($overrides as $row) {
            $permission = (string) $row['permission'];
            $effect = (string) $row['effect'];

            if (! in_array($permission, $known, true)) {
                throw ValidationException::withMessages([
                    'overrides' => ["Unknown permission: {$permission}"],
                ]);
            }

            if (! in_array($effect, ['allow', 'deny'], true)) {
                throw ValidationException::withMessages([
                    'overrides' => ['Override effect must be allow or deny.'],
                ]);
            }

            UserPermissionOverride::query()->create([
                'user_id' => $user->id,
                'permission' => $permission,
                'effect' => $effect,
            ]);
        }
    }

    private function uniquePhone(Subscriber $subscriber, string $phone, ?int $ignoreId = null): string
    {
        $normalized = PhoneNormalizer::saudiMobile($phone);

        if ($normalized === null || ! preg_match('/^5\d{8}$/', $normalized)) {
            throw ValidationException::withMessages([
                'phone' => ['Phone must be a Saudi mobile in 5xxxxxxxx format.'],
            ]);
        }

        $exists = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('phone', $normalized)
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'phone' => ['This phone is already used by another employee.'],
            ]);
        }

        return $normalized;
    }

    private function assertCanGrantAllBranches(User $actor, bool $grantsAllBranches): void
    {
        if ($grantsAllBranches && ! $actor->hasAllBranchAccess()) {
            throw ValidationException::withMessages([
                'all_branches' => ['Only owners and all-branch staff can grant access to all branches.'],
            ]);
        }
    }

    private function uniqueUsername(Subscriber $subscriber, mixed $username, ?int $ignoreId = null): ?string
    {
        if (! filled($username)) {
            return null;
        }

        $normalized = mb_strtolower(trim((string) $username));

        $exists = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereRaw('LOWER(username) = ?', [$normalized])
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'username' => ['This username is already used by another employee.'],
            ]);
        }

        return $normalized;
    }

    private function roleOrFail(Subscriber $subscriber, int $roleId): Role
    {
        $role = Role::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($roleId)
            ->first();

        if ($role === null) {
            throw ValidationException::withMessages([
                'role_id' => ['Role not found.'],
            ]);
        }

        return $role;
    }

    private function assertBranchOwned(Subscriber $subscriber, int $branchId): void
    {
        $exists = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'branch_ids' => ['Branch not found.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertNotProtectedOwnerMutation(User $member, array $data): void
    {
        if (! $this->isOwner($member)) {
            return;
        }

        if (array_key_exists('role_id', $data) || (array_key_exists('is_active', $data) && $data['is_active'] === false)) {
            throw ValidationException::withMessages([
                'user' => ['Owner role and status cannot be changed.'],
            ]);
        }
    }

    private function assertCanViewMember(User $actor, User $member): void
    {
        if ($actor->all_branches || $this->isOwner($actor)) {
            return;
        }

        if ($this->isOwner($member)) {
            abort(404);
        }
    }

    private function isOwner(User $user): bool
    {
        if ($user->relationLoaded('role')) {
            return $user->role?->key === 'owner';
        }

        return $user->role()->where('key', 'owner')->exists();
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        $subscriber->loadMissing('subscription.plan');

        return $subscriber;
    }
}
