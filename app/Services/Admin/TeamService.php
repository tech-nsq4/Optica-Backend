<?php

namespace App\Services\Admin;

use App\Enums\Admin\AdminRole;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Support\Admin\AdminRoleMatrix;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamService
{
    public function __construct(private AdminRoleMatrix $roleMatrix) {}

    /**
     * @return Collection<int, Admin>
     */
    public function list(): Collection
    {
        return Admin::query()
            ->orderByRaw('case when role = ? then 0 else 1 end', [AdminRole::PlatformOwner->value])
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{
     *     roles: list<array{key: string, label: string, protected: bool}>,
     *     permissions: list<array{key: string, label: string, grants: array<string, string>}>
     * }
     */
    public function rolesMatrix(): array
    {
        return $this->roleMatrix->matrix();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        array $data,
        Admin $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Admin {
        $role = AdminRole::from((string) $data['role']);

        if ($role === AdminRole::PlatformOwner) {
            throw ValidationException::withMessages([
                'role' => 'Platform owner accounts cannot be invited through team create.',
            ]);
        }

        $admin = Admin::query()->create([
            'name' => $data['name'],
            'email' => Str::lower((string) $data['email']),
            'password' => Str::password(32),
            'role' => $role,
            'two_factor_required' => true,
            'two_factor_confirmed_at' => null,
            'is_active' => true,
            'last_login_at' => null,
        ]);

        $this->audit($actor, 'admin.team.invited', $ipAddress, $userAgent, [
            'admin_id' => $admin->id,
            'email' => $admin->email,
            'role' => $admin->role->value,
        ]);

        return $admin;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Admin $member,
        array $data,
        Admin $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Admin {
        if (array_key_exists('role', $data)) {
            $newRole = AdminRole::from((string) $data['role']);
            $this->assertRoleChangeAllowed($member, $newRole);
            $member->role = $newRole;
        }

        if (array_key_exists('name', $data)) {
            $member->name = $data['name'];
        }

        if (array_key_exists('two_factor_required', $data)) {
            $member->two_factor_required = (bool) $data['two_factor_required'];

            if ($member->two_factor_required && ! $member->hasTwoFactorEnabled()) {
                $member->two_factor_confirmed_at = null;
            }
        }

        $member->save();

        $this->audit($actor, 'admin.team.updated', $ipAddress, $userAgent, [
            'admin_id' => $member->id,
            'changes' => array_keys($data),
        ]);

        return $member->fresh();
    }

    public function suspend(
        Admin $member,
        Admin $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Admin {
        if ($member->is($actor)) {
            throw ValidationException::withMessages([
                'admin' => 'You cannot suspend your own account.',
            ]);
        }

        if ($member->isProtected()) {
            throw ValidationException::withMessages([
                'admin' => 'Platform owner accounts are protected and cannot be suspended.',
            ]);
        }

        return DB::transaction(function () use ($member, $actor, $ipAddress, $userAgent): Admin {
            $member->is_active = false;
            $member->save();
            $member->tokens()->delete();

            $this->audit($actor, 'admin.team.suspended', $ipAddress, $userAgent, [
                'admin_id' => $member->id,
                'email' => $member->email,
            ]);

            return $member->fresh();
        });
    }

    /**
     * @param  array{password: string, logout_all?: bool}  $data
     */
    public function updatePassword(
        Admin $member,
        array $data,
        Admin $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Admin {
        if ($member->is($actor)) {
            throw ValidationException::withMessages([
                'admin' => 'You cannot reset your own password through team management.',
            ]);
        }

        if ($member->isProtected()) {
            throw ValidationException::withMessages([
                'admin' => 'Platform owner accounts are protected and their password cannot be reset.',
            ]);
        }

        $shouldLogoutAll = (bool) ($data['logout_all'] ?? true);

        return DB::transaction(function () use ($member, $data, $shouldLogoutAll, $actor, $ipAddress, $userAgent): Admin {
            $member->password = (string) $data['password'];
            $member->save();

            if ($shouldLogoutAll) {
                $member->tokens()->delete();
            }

            $this->audit($actor, 'admin.team.password_updated', $ipAddress, $userAgent, [
                'admin_id' => $member->id,
                'email' => $member->email,
                'logout_all' => $shouldLogoutAll,
            ]);

            return $member->fresh();
        });
    }

    private function assertRoleChangeAllowed(Admin $member, AdminRole $newRole): void
    {
        if ($member->role === $newRole) {
            return;
        }

        if ($member->role === AdminRole::PlatformOwner && $newRole !== AdminRole::PlatformOwner) {
            $activeOwners = Admin::query()
                ->where('role', AdminRole::PlatformOwner)
                ->where('is_active', true)
                ->whereKeyNot($member->id)
                ->count();

            if ($activeOwners < 1) {
                throw ValidationException::withMessages([
                    'role' => 'At least one active platform owner is required.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function audit(
        Admin $admin,
        string $action,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $meta = null,
    ): void {
        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
