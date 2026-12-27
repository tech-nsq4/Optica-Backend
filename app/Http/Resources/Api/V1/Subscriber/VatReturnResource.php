<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\VatReturn;
use App\Models\Subscriber\VatReturnLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VatReturn
 */
class VatReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'period_from' => $this->period_from?->toDateString(),
            'period_to' => $this->period_to?->toDateString(),
            'status' => $this->status(),
            'output_vat' => $this->output_vat,
            'input_vat' => $this->input_vat,
            'net_vat' => $this->net_vat,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'closed_by' => $this->whenLoaded('closer', fn (): ?array => $this->userSummary($this->closer)),
            'paid_at' => $this->paid_at?->toDateString(),
            'payment_account' => $this->payment_account?->value,
            'payment_reference' => $this->payment_reference,
            'paid_by' => $this->whenLoaded('payer', fn (): ?array => $this->userSummary($this->payer)),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->whenLoaded('canceller', fn (): ?array => $this->userSummary($this->canceller)),
            'cancel_reason' => $this->cancel_reason,
            'branches' => $this->whenLoaded('lines', fn (): array => $this->lines
                ->map(fn (VatReturnLine $line): array => [
                    'branch_id' => (int) $line->branch_id,
                    'code' => $line->branch?->code,
                    'name' => $line->branch?->name,
                    'output_vat' => $line->output_vat,
                    'input_vat' => $line->input_vat,
                    'net_vat' => $line->net_vat,
                ])
                ->values()
                ->all()),
        ];
    }

    /**
     * @return array{id: int, name: string|null}|null
     */
    private function userSummary(?User $user): ?array
    {
        return $user !== null ? ['id' => $user->id, 'name' => $user->name] : null;
    }
}
