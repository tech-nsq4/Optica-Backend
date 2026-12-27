<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\FixedAsset;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FixedAsset
 */
class FixedAssetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?array => $user === null ? null : ['id' => $user->id, 'name' => $user->name];
        $life = max(1, (int) $this->useful_life_months);
        $proceeds = (int) $this->disposal_proceeds;

        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'name' => $this->name,
            'category' => $this->category,
            'acquisition_type' => $this->acquisition_type->value,
            'acquisition_type_label' => $this->acquisition_type->labelAr(),
            'acquired_at' => $this->acquired_at?->toDateString(),
            'cost' => (int) $this->cost,
            'vat' => (int) $this->vat,
            'salvage_value' => (int) $this->salvage_value,
            'useful_life_months' => (int) $this->useful_life_months,
            'monthly_depreciation' => intdiv($this->depreciableBase(), $life),
            'opening_depreciation' => (int) $this->opening_depreciation,
            'accumulated_depreciation' => $this->accumulatedDepreciation(),
            'book_value' => $this->bookValue(),
            'status' => $this->status(),
            'payment_account' => $this->payment_account?->value,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'created_by' => $this->whenLoaded('creator', fn () => $person($this->creator)),
            'created_at' => $this->created_at?->toIso8601String(),
            'disposal' => $this->disposed_at === null ? null : [
                'disposed_at' => $this->disposed_at->toDateString(),
                'proceeds' => $proceeds,
                'vat' => (int) $this->disposal_vat,
                'account' => $this->disposal_account?->value,
                'gain_loss' => $proceeds - $this->bookValue(),
                'reason' => $this->disposal_reason,
                'disposed_by' => $person($this->disposer),
            ],
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'voided_by' => $this->whenLoaded('voider', fn () => $person($this->voider)),
        ];
    }
}
