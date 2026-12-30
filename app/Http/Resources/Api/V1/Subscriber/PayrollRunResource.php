<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\PayrollLine;
use App\Models\Subscriber\PayrollRun;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PayrollRun
 */
class PayrollRunResource extends JsonResource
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
            'month' => $this->month,
            'period_from' => $this->period_from?->toDateString(),
            'period_to' => $this->period_to?->toDateString(),
            'accrual_date' => $this->accrualDate(),
            'commission_through' => $this->commission_through?->toIso8601String(),
            'status' => $this->status(),
            'total_salary' => (int) $this->total_salary,
            'total_commission' => (int) $this->total_commission,
            'total_deduction' => (int) $this->total_deduction,
            'total_net' => (int) $this->total_net,
            'created_by' => $this->whenLoaded('creator', fn () => $person($this->creator)),
            'created_at' => $this->created_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toDateString(),
            'payment_account' => $this->payment_account?->value,
            'payment_reference' => $this->payment_reference,
            'paid_by' => $this->whenLoaded('payer', fn () => $person($this->payer)),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $person($this->canceller)),
            'cancel_reason' => $this->cancel_reason,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (PayrollLine $line): array => [
                'user_id' => (int) $line->user_id,
                'name' => $line->employee?->name,
                'employee_no' => $line->employee?->employee_no,
                'salary' => (int) $line->salary,
                'commission' => (int) $line->commission,
                'advance_deduction' => (int) $line->advance_deduction,
                'net' => (int) $line->net,
            ])->values()->all()),
        ];
    }
}
