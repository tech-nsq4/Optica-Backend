<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewCost = $this->canViewCost($request);
        $stockByBranch = [];
        $totalQty = 0;

        if ($this->relationLoaded('stock')) {
            foreach ($this->stock as $row) {
                $entry = [
                    'branch_id' => (int) $row->branch_id,
                    'qty' => (int) $row->qty,
                ];

                if ($canViewCost) {
                    $entry['avg_cost'] = (int) $row->avg_cost;
                }

                $stockByBranch[] = $entry;
                $totalQty += (int) $row->qty;
            }
        }

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category === null ? null : [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'name_ar' => $this->category->name_ar,
                'slug' => $this->category->slug,
            ]),
            'brand' => $this->whenLoaded('brand', fn (): ?array => $this->brand === null ? null : [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ]),
            'brand_id' => $this->brand_id,
            'name' => $this->name,
            'attributes' => $this->attributes,
            'cost' => $canViewCost ? $this->cost : null,
            'price' => $this->price,
            'currency' => 'SAR',
            'vat_category' => $this->vat_category?->value,
            'track_stock' => (bool) $this->track_stock,
            'made_to_order' => (bool) $this->made_to_order,
            'min_stock' => (int) $this->min_stock,
            'is_active' => (bool) $this->is_active,
            'category_locked' => $this->when(
                $this->relationLoaded('stockMovements'),
                fn (): bool => $this->stockMovements->isNotEmpty(),
            ),
            'stock_by_branch' => $stockByBranch,
            'total_qty' => $this->track_stock ? $totalQty : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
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
