<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'expense_date' => $this->expense_date?->toDateString(),
            'category' => $this->category?->value,
            'category_label' => $this->category?->labelAr(),
            'description' => $this->description,
            'amount' => (int) $this->amount,
            'tax' => (int) $this->tax,
            'total' => (int) $this->total,
            'method' => $this->method?->value,
            'method_label' => $this->method?->labelAr(),
            'reference' => $this->reference,
            'created_at' => $this->created_at?->toIso8601String(),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
            ]),
        ];
    }
}
