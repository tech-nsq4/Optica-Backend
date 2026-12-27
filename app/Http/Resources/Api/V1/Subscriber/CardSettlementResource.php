<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\CardSettlement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CardSettlement
 */
class CardSettlementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'network' => $this->network?->value,
            'network_label' => $this->network?->labelAr(),
            'settle_date' => $this->settle_date?->toDateString(),
            'gross' => (int) $this->gross,
            'fee' => (int) $this->fee,
            'fee_tax' => (int) $this->fee_tax,
            'net_to_bank' => $this->netToBank(),
            'reference' => $this->reference,
            'voided' => $this->isVoided(),
            'void_reason' => $this->void_reason,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->whenLoaded('voider', fn () => $this->voider === null ? null : [
                'id' => $this->voider->id,
                'name' => $this->voider->name,
            ]),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
        ];
    }
}
