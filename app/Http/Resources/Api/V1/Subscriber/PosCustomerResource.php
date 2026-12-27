<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class PosCustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $insurance = $this->relationLoaded('currentInsurance') ? $this->currentInsurance : null;
        $usedThisYear = $insurance === null ? 0 : $this->usedInsuranceThisYear();
        $opticalCap = $insurance?->optical_cap;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'is_business' => (bool) $this->is_business,
            'insurance' => $insurance === null ? null : [
                'insurer' => $insurance->relationLoaded('insurer') && $insurance->insurer !== null
                    ? [
                        'id' => $insurance->insurer->id,
                        'name' => $insurance->insurer->name,
                        'name_ar' => $insurance->insurer->name_ar,
                    ]
                    : null,
                'policy_no' => $insurance->policy_no,
                'class' => $insurance->class,
                'optical_cap' => $opticalCap,
                'used_this_year' => $usedThisYear,
                'remaining_cap' => $opticalCap === null ? null : max(0, (int) $opticalCap - $usedThisYear),
                'expires_at' => $insurance->expires_at?->toDateString(),
                'is_valid' => $insurance->isValid(),
            ],
            'has_prescription' => false,
        ];
    }
}
