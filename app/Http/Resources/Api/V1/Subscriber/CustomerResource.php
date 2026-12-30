<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $nationalId = $this->national_id;
        $canViewPii = $this->canViewPii($request);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'national_id' => $canViewPii ? $nationalId : null,
            'national_id_masked' => $this->maskNationalId($nationalId),
            'birth_date' => $this->birth_date?->toDateString(),
            'gender' => $this->gender?->value,
            'preferred_channel' => $this->preferred_channel?->value,
            'is_business' => (bool) $this->is_business,
            'vat_number' => $this->vat_number,
            'cr_number' => $this->cr_number,
            'address' => $this->address,
            'marketing_consent' => (bool) $this->marketing_consent,
            'health_data_consent' => (bool) $this->health_data_consent,
            'last_branch' => $this->whenLoaded('lastBranch', fn (): ?array => $this->lastBranch === null ? null : [
                'id' => $this->lastBranch->id,
                'code' => $this->lastBranch->code,
                'name' => $this->lastBranch->name,
            ]),
            'total_purchases' => (int) $this->total_purchases,
            'visits_count' => (int) ($this->visits_count ?? $this->prescriptions_count ?? 0),
            'currency' => 'SAR',
            'insurance' => $this->whenLoaded(
                'currentInsurance',
                fn () => $this->currentInsurance === null
                    ? null
                    : (new CustomerInsuranceResource($this->currentInsurance))->resolve(),
            ),
            'last_exam_at' => $this->last_exam_at?->toIso8601String(),
            'last_exam_date' => $this->last_exam_at?->toDateString(),
            'next_exam_at' => null,
            'archived_at' => $this->archived_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function canViewPii(Request $request): bool
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->role_id === null) {
            return true;
        }

        return $user->hasPermission('customers.view_pii');
    }

    private function maskNationalId(?string $nationalId): ?string
    {
        if ($nationalId === null || strlen($nationalId) < 4) {
            return $nationalId;
        }

        return substr($nationalId, 0, 1).str_repeat('•', max(strlen($nationalId) - 3, 1)).substr($nationalId, -2);
    }
}
