<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Supplier
 */
class SupplierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'vat_number' => $this->vat_number,
            'payment_terms_days' => (int) ($this->payment_terms_days ?? 30),
            'notes' => $this->notes,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
