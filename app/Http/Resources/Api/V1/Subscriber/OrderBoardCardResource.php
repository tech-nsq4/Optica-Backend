<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderBoardCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = $this->items
            ->map(fn ($item): string => trim(($item->brand_name ? $item->brand_name.' ' : '').$item->name))
            ->filter()
            ->take(2)
            ->implode(' · ');

        return [
            'id' => $this->id,
            'number' => $this->number,
            'stage' => $this->stage->value,
            'stage_label' => $this->stage->labelAr(),
            'due_at' => $this->due_at?->toDateString(),
            'is_late' => $this->isLate(),
            'is_due_today' => $this->due_at?->isToday() ?? false,
            'total' => (int) $this->total,
            'deposit' => (int) $this->deposit,
            'insurance_share' => (int) $this->insurance_share,
            'balance_due' => $this->balanceDue(),
            'currency' => 'SAR',
            'notified_at' => $this->notified_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'lab' => $this->whenLoaded('lab', fn (): ?array => $this->lab === null ? null : [
                'id' => $this->lab->id,
                'name' => $this->lab->name,
                'is_internal' => (bool) $this->lab->is_internal,
            ]),
            'items_summary' => $summary !== '' ? $summary : null,
            'lens_type' => $this->lens_type,
            'frame_source' => $this->frame_source?->value,
            'cashier' => $this->whenLoaded('cashier', fn (): ?array => $this->cashier === null ? null : [
                'id' => $this->cashier->id,
                'name' => $this->cashier->name,
            ]),
        ];
    }
}
