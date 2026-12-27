<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Enums\Subscriber\InvoiceType;
use App\Models\Subscriber\CustomerInsurance;
use App\Models\Subscriber\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerInsurance
 */
class CustomerInsuranceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $usedThisYear = (int) Invoice::query()
            ->where('customer_id', $this->customer_id)
            ->where('type', InvoiceType::Sale)
            ->whereYear('issued_at', now()->year)
            ->sum('insurance_share');

        return [
            'id' => $this->id,
            'insurer_id' => $this->insurer_id,
            'insurer' => $this->whenLoaded('insurer', fn (): ?array => $this->insurer === null ? null : [
                'id' => $this->insurer->id,
                'name' => $this->insurer->name,
                'name_ar' => $this->insurer->name_ar,
                'nphies_payer_id' => $this->insurer->nphies_payer_id,
                'payer_license' => $this->insurer->payer_license,
            ]),
            'policy_no' => $this->policy_no,
            'member_no' => $this->member_no,
            'class' => $this->class,
            'optical_cap' => $this->optical_cap,
            'used_this_year' => $usedThisYear,
            'remaining_cap' => $this->optical_cap === null
                ? null
                : max(0, (int) $this->optical_cap - $usedThisYear),
            'starts_at' => $this->starts_at?->toDateString(),
            'expires_at' => $this->expires_at?->toDateString(),
            'is_valid' => $this->isValid(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
