<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\ExamFollowUp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExamFollowUp
 */
class ExamFollowUpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->labelAr(),
            'reason' => $this->reason?->value,
            'reason_label' => $this->reason?->labelAr(),
            'note' => $this->note,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn (): ?array => $this->branch === null ? null : [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
            ]),
            'prescription_id' => $this->prescription_id,
            'prescription' => $this->whenLoaded('prescription', function (): ?array {
                if ($this->prescription === null) {
                    return null;
                }

                return [
                    'id' => $this->prescription->id,
                    'type' => $this->prescription->type?->value,
                    'type_label' => $this->prescription->type?->labelAr(),
                    'status' => $this->prescription->status?->value,
                    'od_summary' => $this->prescription->odSummary(),
                    'os_summary' => $this->prescription->osSummary(),
                    'pd_far' => $this->prescription->pd_far !== null ? (float) $this->prescription->pd_far : null,
                    'examined_at' => $this->prescription->examined_at?->toIso8601String(),
                    'examiner' => $this->prescription->relationLoaded('examiner') && $this->prescription->examiner !== null
                        ? [
                            'id' => $this->prescription->examiner->id,
                            'name' => $this->prescription->examiner->name,
                            'title' => $this->prescription->examiner->title,
                        ]
                        : null,
                ];
            }),
            'has_hold' => $this->sale_hold_id !== null,
            'sale_hold_id' => $this->sale_hold_id,
            'invoice_id' => $this->invoice_id,
            'invoice' => $this->whenLoaded('invoice', fn (): ?array => $this->invoice === null ? null : [
                'id' => $this->invoice->id,
                'number' => $this->invoice->number,
                'total' => (int) $this->invoice->total,
            ]),
            'closed_by' => $this->whenLoaded('closedBy', fn (): ?array => $this->closedBy === null ? null : [
                'id' => $this->closedBy->id,
                'name' => $this->closedBy->name,
            ]),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
