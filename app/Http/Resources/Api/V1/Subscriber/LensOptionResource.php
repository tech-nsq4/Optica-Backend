<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\LensOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LensOption
 */
class LensOptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind?->value,
            'name' => $this->name,
            'is_active' => (bool) $this->is_active,
            'sort' => (int) $this->sort,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
