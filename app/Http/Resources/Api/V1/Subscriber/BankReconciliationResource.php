<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\BankReconciliation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BankReconciliation
 */
class BankReconciliationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?array => $user === null ? null : ['id' => $user->id, 'name' => $user->name];

        return [
            'id' => $this->id,
            'account' => $this->whenLoaded('account', fn () => [
                'id' => $this->account?->id,
                'code' => $this->account?->code,
                'name' => $this->account?->name,
            ]),
            'month' => $this->month,
            'period_from' => $this->period_from?->toDateString(),
            'period_to' => $this->period_to?->toDateString(),
            'statement_opening' => (int) $this->statement_opening,
            'statement_closing' => (int) $this->statement_closing,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'lines_count' => $this->whenCounted('lines', fn () => (int) $this->lines_count),
            'matched_lines_count' => $this->when(isset($this->matched_lines_count), fn () => (int) $this->matched_lines_count),
            'book_balance' => $this->book_balance,
            'outstanding_deposits' => $this->outstanding_deposits,
            'outstanding_withdrawals' => $this->outstanding_withdrawals,
            'created_by' => $this->whenLoaded('creator', fn () => $person($this->creator)),
            'created_at' => $this->created_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'closed_by' => $this->whenLoaded('closer', fn () => $person($this->closer)),
        ];
    }
}
