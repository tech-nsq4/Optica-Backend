<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\EmployeeAdvance;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeAdvance
 */
class EmployeeAdvanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?array => $user === null ? null : ['id' => $user->id, 'name' => $user->name];

        return [
            'id' => $this->id,
            'branch_id' => (int) $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'user_id' => (int) $this->user_id,
            'employee' => $this->whenLoaded('employee', fn () => $person($this->employee)),
            'advance_date' => $this->advance_date?->toDateString(),
            'amount' => (int) $this->amount,
            'account' => $this->account?->value,
            'notes' => $this->notes,
            'voided' => $this->isVoided(),
            'void_reason' => $this->void_reason,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->whenLoaded('voider', fn () => $person($this->voider)),
            'created_by' => $this->whenLoaded('creator', fn () => $person($this->creator)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
