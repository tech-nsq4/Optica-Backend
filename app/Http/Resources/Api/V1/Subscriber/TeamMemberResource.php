<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class TeamMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'username' => $this->username,
            'email' => $this->email,
            'title' => $this->title,
            'employee_no' => $this->employee_no,
            'national_id' => $this->national_id,
            'role_id' => $this->role_id,
            'role' => $this->whenLoaded('role', fn (): ?array => $this->role === null ? null : [
                'id' => $this->role->id,
                'key' => $this->role->key,
                'name' => $this->role->name,
            ]),
            'all_branches' => (bool) $this->all_branches,
            'is_system_admin' => (bool) $this->is_system_admin,
            'commission_rate' => (float) ($this->commission_rate ?? 0),
            'salary' => (int) ($this->salary ?? 0),
            'default_branch_id' => $this->default_branch_id,
            'default_branch' => $this->whenLoaded('defaultBranch', fn (): ?array => $this->defaultBranch === null ? null : [
                'id' => $this->defaultBranch->id,
                'code' => $this->defaultBranch->code,
                'name' => $this->defaultBranch->name,
            ]),
            'branches' => $this->whenLoaded('branches', fn () => $this->branches->map(fn ($branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ])->values()->all()),
            'overrides' => $this->whenLoaded('permissionOverrides', fn () => $this->permissionOverrides->map(fn ($row): array => [
                'permission' => $row->permission,
                'effect' => $row->effect,
            ])->values()->all()),
            'must_change_password' => (bool) $this->must_change_password,
            'is_active' => (bool) $this->is_active,
            'login_hours' => $this->login_hours,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'is_owner' => $this->whenLoaded('role', fn (): bool => $this->role?->key === 'owner'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
