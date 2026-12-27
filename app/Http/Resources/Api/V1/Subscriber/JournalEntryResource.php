<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalEntry
 */
class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'branch_id' => (int) $this->branch_id,
            'entry_date' => $this->entry_date?->toDateString(),
            'notes' => $this->notes,
            'is_auto' => $this->isAutomatic(),
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'reverses_entry_id' => $this->reverses_entry_id,
            'total' => (int) $this->total,
            'voided' => $this->isVoided(),
            'void_reason' => $this->void_reason,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'lines' => $this->whenLoaded('lines', function () {
                return $this->lines->map(function ($line): array {
                    return [
                        'id' => $line->id,
                        'account_id' => (int) $line->account_id,
                        'code' => $line->account?->code,
                        'account_name' => $line->account?->name,
                        'branch_id' => $line->branch_id !== null ? (int) $line->branch_id : null,
                        'debit' => (int) $line->debit,
                        'credit' => (int) $line->credit,
                        'description' => $line->description,
                        'employee' => $line->employee,
                    ];
                })->values()->all();
            }),
        ];
    }
}
