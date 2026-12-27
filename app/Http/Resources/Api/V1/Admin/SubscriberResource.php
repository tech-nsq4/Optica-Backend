<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Enums\Shared\SubscriberStatus;
use App\Models\Subscriber\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Subscriber
 */
class SubscriberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $plan = $this->relationLoaded('subscription') ? $this->subscription?->plan : null;

        $branchesCount = $this->branches_count
            ?? ($this->relationLoaded('branches') ? $this->branches->count() : null);

        $zatcaLinked = $this->relationLoaded('branches')
            ? $this->branches->where('zatca_status', 'production')->count()
            : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_en' => $this->name_en,
            'slug' => $this->slug,
            'city' => $this->city,
            'city_id' => $this->city_id,
            'area_id' => $this->area_id,
            'location' => [
                'city' => $this->whenLoaded('cityLocation', fn () => $this->cityLocation ? [
                    'id' => $this->cityLocation->id,
                    'name' => $this->cityLocation->name,
                    'name_ar' => $this->cityLocation->name_ar,
                    'slug' => $this->cityLocation->slug,
                ] : null),
                'area' => $this->whenLoaded('area', fn () => $this->area ? [
                    'id' => $this->area->id,
                    'name' => $this->area->name,
                    'name_ar' => $this->area->name_ar,
                    'slug' => $this->area->slug,
                ] : null),
            ],
            'vat_number' => $this->vat_number,
            'cr_number' => $this->cr_number,
            'owner' => [
                'name' => $this->owner_name,
                'phone' => $this->owner_phone,
                'email' => $this->owner_email,
            ],
            'status' => $this->status?->value,
            'trial_ends_at' => $this->trial_ends_at?->toIso8601String(),
            'trial_days_remaining' => $this->trial_ends_at
                ? (int) max(0, now()->diffInDays($this->trial_ends_at, false))
                : null,
            'past_due_days' => $this->pastDueDays(),
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'suspend_reason' => $this->suspend_reason,
            'plan' => $plan ? [
                'id' => $plan->id,
                'name' => $plan->name,
                'name_ar' => $plan->name_ar,
                'slug' => $plan->slug,
                'price' => $plan->price,
                'pricing' => $plan->pricing?->value,
            ] : null,
            'subscription' => $this->relationLoaded('subscription') && $this->subscription ? [
                'id' => $this->subscription->id,
                'status' => $this->subscription->status?->value,
                'monthly_amount' => $this->subscription->monthly_amount,
                'branch_count' => $this->subscription->branch_count,
                'discount_pct' => (float) $this->subscription->discount_pct,
                'billing_period' => $this->subscription->billing_period,
                'start_mode' => $this->subscription->start_mode,
                'starts_at' => $this->subscription->starts_at?->toIso8601String(),
                'renews_at' => $this->subscription->renews_at?->toIso8601String(),
                'trial_ends_at' => $this->subscription->trial_ends_at?->toIso8601String(),
            ] : null,
            'branches_count' => $branchesCount,
            'users_count' => 0,
            'invoices_this_month' => 0,
            'zatca' => [
                'linked_branches' => $zatcaLinked,
                'total_branches' => $branchesCount,
            ],
            'branches' => $this->when($this->relationLoaded('branches'), function () {
                return $this->branches->map(fn ($branch) => [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'city' => $branch->city,
                    'phone' => $branch->phone,
                    'zatca_status' => $branch->zatca_status,
                    'is_active' => $branch->is_active,
                ])->values();
            }),
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function pastDueDays(): ?int
    {
        if ($this->status !== SubscriberStatus::PastDue) {
            return null;
        }

        if (! $this->relationLoaded('subscription') || $this->subscription?->renews_at === null) {
            return null;
        }

        return (int) max(0, $this->subscription->renews_at->diffInDays(now()));
    }
}
