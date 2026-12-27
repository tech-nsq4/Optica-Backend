<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Shared\City;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin City
 */
class CityResource extends JsonResource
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
            'slug' => $this->slug,
            'is_active' => (bool) $this->is_active,
            'sort' => $this->sort,
            'areas_count' => $this->when(isset($this->areas_count), (int) $this->areas_count),
            'areas' => AreaResource::collection($this->whenLoaded('areas')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
