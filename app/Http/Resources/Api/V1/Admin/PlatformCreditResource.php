<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Admin\PlatformCredit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlatformCredit
 */
class PlatformCreditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subscriber_id' => $this->subscriber_id,
            'amount' => (int) $this->amount,
            'reason' => $this->reason,
            'created_by_admin' => $this->whenLoaded('createdByAdmin', fn (): ?array => $this->createdByAdmin === null ? null : [
                'id' => $this->createdByAdmin->id,
                'name' => $this->createdByAdmin->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
