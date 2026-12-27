<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Claim;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Claim
 */
class ClaimResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'number' => $this->number,
            'type' => $this->type->value,
            'type_label' => $this->type->labelAr(),
            'status' => $this->status->value,
            'status_label' => $this->status->labelAr(),
            'source' => $this->source->value,
            'amount' => (int) $this->amount,
            'approved_amount' => $this->approved_amount === null ? null : (int) $this->approved_amount,
            'gateway_ref' => $this->gateway_ref,
            'rejection_reason' => $this->rejection_reason,
            'eligibility' => $this->eligibility_snapshot,
            'currency' => 'SAR',
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'paid_reference' => $this->paid_reference,
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'insurer' => $this->whenLoaded('insurer', fn (): ?array => $this->insurer === null ? null : [
                'id' => $this->insurer->id,
                'name' => $this->insurer->name,
                'name_ar' => $this->insurer->name_ar,
                'nphies_payer_id' => $this->insurer->nphies_payer_id,
            ]),
            'invoice' => $this->whenLoaded('invoice', fn (): ?array => $this->invoice === null ? null : [
                'id' => $this->invoice->id,
                'number' => $this->invoice->number,
            ]),
            'branch' => $this->whenLoaded('branch', fn (): ?array => $this->branch === null ? null : [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
