<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\FiscalYearClosing;
use App\Models\Subscriber\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FiscalYearClosing
 */
class FiscalYearClosingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'year' => $this->year,
            'closed_through' => $this->closed_through?->toDateString(),
            'status' => $this->isActive() ? 'closed' : 'reopened',
            'net_profit' => $this->net_profit,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'closed_by' => $this->whenLoaded('closer', fn (): ?array => $this->closer !== null
                ? ['id' => $this->closer->id, 'name' => $this->closer->name]
                : null),
            'reopened_at' => $this->reopened_at?->toIso8601String(),
            'reopened_by' => $this->whenLoaded('reopener', fn (): ?array => $this->reopener !== null
                ? ['id' => $this->reopener->id, 'name' => $this->reopener->name]
                : null),
            'reopen_reason' => $this->reopen_reason,
            'entries' => $this->whenLoaded('entries', fn (): array => $this->entries
                ->map(fn (JournalEntry $entry): array => [
                    'id' => $entry->id,
                    'number' => $entry->number,
                    'branch_id' => (int) $entry->branch_id,
                    'total' => (int) $entry->total,
                    'voided' => $entry->isVoided(),
                ])
                ->values()
                ->all()),
        ];
    }
}
