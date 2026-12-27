<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Shared\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Plan
 */
class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_ar' => $this->name_ar,
            'slug' => $this->slug,
            'price' => $this->price,
            'pricing' => $this->pricing?->value,
            'branch_limit' => $this->branch_limit,
            'user_limit' => $this->user_limit,
            'sms_quota' => $this->sms_quota,
            'features' => $this->features ?? [],
            'is_public' => (bool) $this->is_public,
            'is_active' => (bool) $this->is_active,
            'sort' => $this->sort,
            'subscribers' => [
                'total' => (int) ($this->subscribers_count ?? 0),
                'active' => (int) ($this->active_subscribers_count ?? 0),
                'trial' => (int) ($this->trial_subscribers_count ?? 0),
                'suspended' => (int) ($this->suspended_subscribers_count ?? 0),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
