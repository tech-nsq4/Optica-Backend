<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\TreasuryEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TreasuryEntry
 */
class TreasuryEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'entry_date' => $this->entry_date?->toDateString(),
            'kind' => $this->kind?->value,
            'kind_label' => $this->kind?->labelAr(),
            'account' => $this->account?->value,
            'account_label' => $this->account?->labelAr(),
            'target_account' => $this->target_account?->value,
            'target_account_label' => $this->target_account?->labelAr(),
            'counter_account_id' => $this->counter_account_id !== null ? (int) $this->counter_account_id : null,
            'counter_account' => $this->whenLoaded('counterAccount', fn () => $this->counterAccount === null ? null : [
                'id' => $this->counterAccount->id,
                'code' => $this->counterAccount->code,
                'name' => $this->counterAccount->name,
            ]),
            'amount' => (int) $this->amount,
            'description' => $this->description,
            'reference' => $this->reference,
            'created_at' => $this->created_at?->toIso8601String(),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
        ];
    }
}
