<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Prescription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Prescription
 */
class PrescriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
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
            'examiner_id' => $this->examiner_id,
            'examiner' => $this->whenLoaded('examiner', fn (): ?array => $this->examiner === null ? null : [
                'id' => $this->examiner->id,
                'name' => $this->examiner->name,
                'title' => $this->examiner->title,
            ]),
            'appointment_id' => $this->appointment_id,
            'amended_from_id' => $this->amended_from_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->labelAr(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->labelAr(),
            'needs_glasses' => (bool) $this->needs_glasses,
            'od' => [
                'sph' => $this->nullableFloat($this->od_sph),
                'cyl' => $this->nullableFloat($this->od_cyl),
                'axis' => $this->od_axis,
                'add' => $this->nullableFloat($this->od_add),
                'prism' => $this->nullableFloat($this->od_prism),
                'base' => $this->od_base,
                'va' => $this->od_va,
                'summary' => $this->odSummary(),
            ],
            'os' => [
                'sph' => $this->nullableFloat($this->os_sph),
                'cyl' => $this->nullableFloat($this->os_cyl),
                'axis' => $this->os_axis,
                'add' => $this->nullableFloat($this->os_add),
                'prism' => $this->nullableFloat($this->os_prism),
                'base' => $this->os_base,
                'va' => $this->os_va,
                'summary' => $this->osSummary(),
            ],
            'pd_far' => $this->nullableFloat($this->pd_far),
            'pd_near' => $this->nullableFloat($this->pd_near),
            'pd_od' => $this->nullableFloat($this->pd_od),
            'pd_os' => $this->nullableFloat($this->pd_os),
            'iop_od' => $this->nullableFloat($this->iop_od),
            'iop_os' => $this->nullableFloat($this->iop_os),
            'k_readings' => $this->k_readings,
            'cl_bc' => $this->nullableFloat($this->cl_bc),
            'cl_dia' => $this->nullableFloat($this->cl_dia),
            'cl_brand' => $this->cl_brand,
            'notes' => $this->notes,
            'amend_reason' => $this->amend_reason,
            'examined_at' => $this->examined_at?->toIso8601String(),
            'order' => $this->whenLoaded('order', fn (): ?array => $this->order === null ? null : [
                'id' => $this->order->id,
                'number' => $this->order->number,
                'stage' => $this->order->stage?->value,
            ]),
            'previous' => $this->whenLoaded('previousPrescription', fn (): ?array => $this->previousPrescription === null
                ? null
                : [
                    'id' => $this->previousPrescription->id,
                    'examined_at' => $this->previousPrescription->examined_at?->toIso8601String(),
                    'examiner' => $this->previousPrescription->relationLoaded('examiner') && $this->previousPrescription->examiner !== null
                        ? [
                            'id' => $this->previousPrescription->examiner->id,
                            'name' => $this->previousPrescription->examiner->name,
                        ]
                        : null,
                    'od' => [
                        'sph' => $this->nullableFloat($this->previousPrescription->od_sph),
                        'cyl' => $this->nullableFloat($this->previousPrescription->od_cyl),
                        'axis' => $this->previousPrescription->od_axis,
                        'summary' => $this->previousPrescription->odSummary(),
                    ],
                    'os' => [
                        'sph' => $this->nullableFloat($this->previousPrescription->os_sph),
                        'cyl' => $this->nullableFloat($this->previousPrescription->os_cyl),
                        'axis' => $this->previousPrescription->os_axis,
                        'summary' => $this->previousPrescription->osSummary(),
                    ],
                    'pd_far' => $this->nullableFloat($this->previousPrescription->pd_far),
                ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
