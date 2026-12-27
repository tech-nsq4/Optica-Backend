<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Shared\Insurer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Insurer
 */
class InsurerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_ar' => $this->name_ar,
            'nphies_payer_id' => $this->nphies_payer_id,
            'payer_license' => $this->payer_license,
            'is_active' => (bool) $this->is_active,
            'sort' => $this->sort,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
