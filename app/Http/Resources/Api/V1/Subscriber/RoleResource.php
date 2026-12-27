<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'is_system' => (bool) $this->is_system,
            'is_owner' => $this->isOwner(),
            'permissions' => array_values((array) $this->permissions),
            'permissions_count' => count((array) $this->permissions),
            'users_count' => (int) ($this->users_count ?? 0),
            'limits' => $this->whenLoaded('limits', fn (): ?array => $this->limits === null ? null : [
                'max_discount_pct' => (int) $this->limits->max_discount_pct,
                'max_return_amount' => (int) $this->limits->max_return_amount,
                'invoice_days' => (int) $this->limits->invoice_days,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
