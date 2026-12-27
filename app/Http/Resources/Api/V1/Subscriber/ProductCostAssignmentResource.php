<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\ProductCostAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductCostAssignment
 */
class ProductCostAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?array => $user === null ? null : ['id' => $user->id, 'name' => $user->name];

        return [
            'id' => $this->id,
            'product' => $this->whenLoaded('product', fn () => [
                'id' => $this->product?->id,
                'sku' => $this->product?->sku,
                'name' => $this->product?->name,
            ]),
            'unit_cost' => (int) $this->unit_cost,
            'previous_cost' => $this->previous_cost,
            'qty' => (int) $this->qty,
            'value' => (int) $this->value,
            'branches' => $this->branches,
            'notes' => $this->notes,
            'created_by' => $this->whenLoaded('creator', fn () => $person($this->creator)),
            'created_at' => $this->created_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $person($this->canceller)),
            'cancel_reason' => $this->cancel_reason,
        ];
    }
}
