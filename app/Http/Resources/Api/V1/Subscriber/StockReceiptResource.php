<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\StockReceipt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockReceipt
 */
class StockReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewCost = $this->canViewCost($request);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'supplier_invoice_no' => $this->supplier_invoice_no,
            'note' => $this->note,
            'items_count' => (int) $this->items_count,
            'pieces_count' => (int) $this->pieces_count,
            'total_cost' => $canViewCost ? (int) $this->total_cost : null,
            'received_at' => $this->received_at?->toIso8601String(),
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier?->id,
                'name' => $this->supplier?->name,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'receiver' => $this->whenLoaded('receiver', fn () => [
                'id' => $this->receiver?->id,
                'name' => $this->receiver?->name,
            ]),
            'items' => $this->whenLoaded('items', function () use ($canViewCost) {
                return $this->items->map(function ($item) use ($canViewCost): array {
                    $row = [
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product?->name,
                        'sku' => $item->product?->sku,
                        'qty' => (int) $item->qty,
                    ];

                    if ($canViewCost) {
                        $row['unit_cost'] = (int) $item->unit_cost;
                        $row['line_total'] = (int) $item->line_total;
                    }

                    return $row;
                })->values()->all();
            }),
        ];
    }

    private function canViewCost(Request $request): bool
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->role_id === null) {
            return true;
        }

        return $user->hasPermission('inventory.view_cost');
    }
}
