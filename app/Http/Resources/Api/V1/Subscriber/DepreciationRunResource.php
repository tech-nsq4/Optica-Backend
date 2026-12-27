<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\DepreciationLine;
use App\Models\Subscriber\DepreciationRun;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DepreciationRun
 */
class DepreciationRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $person = fn (?User $user): ?array => $user === null ? null : ['id' => $user->id, 'name' => $user->name];

        return [
            'id' => $this->id,
            'month' => $this->month,
            'period_to' => $this->period_to?->toDateString(),
            'status' => $this->isCancelled() ? 'cancelled' : 'recorded',
            'total' => (int) $this->total,
            'created_by' => $this->whenLoaded('creator', fn () => $person($this->creator)),
            'created_at' => $this->created_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by' => $this->whenLoaded('canceller', fn () => $person($this->canceller)),
            'cancel_reason' => $this->cancel_reason,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (DepreciationLine $line): array => [
                'fixed_asset_id' => (int) $line->fixed_asset_id,
                'name' => $line->asset?->name,
                'branch_id' => (int) $line->branch_id,
                'branch' => $line->branch === null ? null : [
                    'id' => $line->branch->id,
                    'code' => $line->branch->code,
                    'name' => $line->branch->name,
                ],
                'amount' => (int) $line->amount,
            ])->values()->all()),
        ];
    }
}
