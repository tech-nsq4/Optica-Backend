<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class PosProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'price' => (int) $this->price,
            'currency' => 'SAR',
            'track_stock' => (bool) $this->track_stock,
            'made_to_order' => (bool) $this->made_to_order,
            'attributes' => $this->attributes,
            'category' => $this->whenLoaded('category', fn (): ?array => $this->category === null ? null : [
                'id' => $this->category->id,
                'slug' => $this->category->slug,
                'name' => $this->category->name,
                'name_ar' => $this->category->name_ar,
            ]),
            'brand' => $this->whenLoaded('brand', fn (): ?array => $this->brand === null ? null : [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ]),
            'branch_qty' => $this->track_stock
                ? (int) ($this->getAttribute('pos_branch_qty') ?? 0)
                : null,
        ];
    }
}
