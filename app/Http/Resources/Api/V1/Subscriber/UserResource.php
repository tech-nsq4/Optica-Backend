<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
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
            'all_branches' => (bool) $this->all_branches,
            'is_system_admin' => (bool) $this->is_system_admin,
            'default_branch_id' => $this->default_branch_id,
            'role_id' => $this->role_id,
            'role' => $this->whenLoaded('role', function (): ?array {
                if ($this->role === null) {
                    return null;
                }

                return [
                    'id' => $this->role->id,
                    'key' => $this->role->key,
                    'name' => $this->role->name,
                    'description' => $this->role->description,
                    'is_system' => (bool) $this->role->is_system,
                    'is_owner' => $this->role->isOwner(),
                    'permissions' => array_values((array) $this->role->permissions),
                    'limits' => $this->role->relationLoaded('limits') && $this->role->limits !== null
                        ? [
                            'max_discount_pct' => (int) $this->role->limits->max_discount_pct,
                            'max_return_amount' => (int) $this->role->limits->max_return_amount,
                            'invoice_days' => (int) $this->role->limits->invoice_days,
                        ]
                        : null,
                ];
            }),
            'permissions' => $this->when(
                $this->relationLoaded('role'),
                fn (): array => $this->effectivePermissions(),
            ),
            'must_change_password' => (bool) $this->must_change_password,
            'is_active' => (bool) $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'subscriber' => $this->whenLoaded('subscriber', function (): ?array {
                if ($this->subscriber === null) {
                    return null;
                }

                return [
                    'id' => $this->subscriber->id,
                    'name' => $this->subscriber->name,
                    'slug' => $this->subscriber->slug,
                    'status' => $this->subscriber->status?->value,
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
