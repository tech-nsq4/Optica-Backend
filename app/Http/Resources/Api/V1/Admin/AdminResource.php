<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Admin\Admin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Admin
 */
class AdminResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role?->value,
            'role_label' => $this->role?->label(),
            'is_active' => (bool) $this->is_active,
            'status' => $this->membershipStatus(),
            'is_protected' => $this->isProtected(),
            'two_factor_status' => $this->twoFactorStatus(),
            'two_factor_required' => (bool) $this->two_factor_required,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'permissions' => $this->permissionKeys(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
