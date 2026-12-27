<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Enums\Subscriber\OrderStage;
use App\Models\Subscriber\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $next = $this->stage->nextForward();
        $balanceDue = $this->balanceDue();

        return [
            'id' => $this->id,
            'number' => $this->number,
            'stage' => $this->stage->value,
            'stage_label' => $this->stage->labelAr(),
            'due_at' => $this->due_at?->toDateString(),
            'is_late' => $this->isLate(),
            'lab_ref' => $this->lab_ref,
            'lab_note' => $this->lab_note,
            'seg_height' => $this->seg_height,
            'lens_type_id' => $this->lens_type_id,
            'lens_type' => $this->lens_type,
            'coatings' => $this->coatings ?? [],
            'tint' => $this->tint,
            'pd_right' => $this->pd_right !== null ? (float) $this->pd_right : null,
            'pd_left' => $this->pd_left !== null ? (float) $this->pd_left : null,
            'seg_height_right' => $this->seg_height_right !== null ? (float) $this->seg_height_right : null,
            'seg_height_left' => $this->seg_height_left !== null ? (float) $this->seg_height_left : null,
            'frame_source' => $this->frame_source?->value,
            'prescription' => $this->prescriptionSnapshot(),
            'prescription_snapshot' => $this->prescriptionSnapshot(),
            'total' => (int) $this->total,
            'deposit' => (int) $this->deposit,
            'insurance_share' => (int) $this->insurance_share,
            'balance_due' => $balanceDue,
            'currency' => 'SAR',
            'notified_at' => $this->notified_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'actions' => [
                'can_advance' => $next !== null && ! ($next === OrderStage::Delivered && $balanceDue > 0),
                'next_stage' => $next?->value,
                'next_stage_label' => $next?->labelAr(),
                'can_return_to_lab' => $this->stage === OrderStage::Qc,
                'can_deliver' => $this->stage === OrderStage::Ready,
                'can_notify' => $this->stage === OrderStage::Ready,
                'requires_collection' => $this->stage === OrderStage::Ready && $balanceDue > 0,
            ],
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
                'insurance' => $this->customer->relationLoaded('currentInsurance')
                    ? ($this->customer->currentInsurance === null
                        ? null
                        : (new CustomerInsuranceResource($this->customer->currentInsurance))->resolve())
                    : null,
            ]),
            'lab' => $this->whenLoaded('lab', fn (): ?array => $this->lab === null ? null : [
                'id' => $this->lab->id,
                'name' => $this->lab->name,
                'is_internal' => (bool) $this->lab->is_internal,
            ]),
            'branch' => $this->whenLoaded('branch', fn (): ?array => $this->branch === null ? null : [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'invoice' => $this->whenLoaded('invoice', fn (): ?array => $this->invoice === null ? null : [
                'id' => $this->invoice->id,
                'number' => $this->invoice->number,
                'paid' => (int) $this->invoice->paid,
                'payment_status' => $this->invoice->payment_status?->value,
            ]),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'sku' => $item->sku,
                'name' => $item->name,
                'brand_name' => $item->brand_name,
                'category_slug' => $item->category_slug,
                'qty' => (int) $item->qty,
                'unit_price' => (int) $item->unit_price,
            ])->values()->all()),
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($event): array => [
                'id' => $event->id,
                'stage' => $event->stage->value,
                'stage_label' => $event->stage->labelAr(),
                'note' => $event->note,
                'user' => $event->user === null ? null : [
                    'id' => $event->user->id,
                    'name' => $event->user->name,
                ],
                'created_at' => $event->created_at?->toIso8601String(),
            ])->values()->all()),
        ];
    }

    /**
     * Orders sold before snapshots were taken fall back to their linked prescription.
     *
     * @return array<string, mixed>|null
     */
    private function prescriptionSnapshot(): ?array
    {
        if ($this->prescription_snapshot !== null) {
            return $this->prescription_snapshot;
        }

        if (! $this->relationLoaded('prescription') || $this->prescription === null) {
            return null;
        }

        return $this->prescription->snapshot();
    }
}
