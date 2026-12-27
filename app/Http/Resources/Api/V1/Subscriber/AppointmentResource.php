<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Appointment
 */
class AppointmentResource extends JsonResource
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
            'type' => $this->type?->value,
            'type_label' => $this->type?->labelAr(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->starts_at !== null
                ? $this->endsAt()->toIso8601String()
                : null,
            'duration_min' => (int) $this->duration_min,
            'status' => $this->status?->value,
            'status_label' => $this->status?->labelAr(),
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', fn (): ?array => $this->order === null ? null : [
                'id' => $this->order->id,
                'number' => $this->order->number,
            ]),
            'send_reminder' => (bool) $this->send_reminder,
            'reminder_sent_at' => $this->reminder_sent_at?->toIso8601String(),
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
