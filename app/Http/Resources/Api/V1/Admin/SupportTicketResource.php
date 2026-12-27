<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Admin\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupportTicket
 */
class SupportTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => (int) $this->number,
            'subject' => $this->subject,
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->labelAr(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->labelAr(),
            'context' => $this->context,
            'age_seconds' => $this->created_at?->diffInSeconds(now()),
            'subscriber' => $this->whenLoaded('subscriber', fn (): ?array => $this->subscriber === null ? null : [
                'id' => $this->subscriber->id,
                'name' => $this->subscriber->name,
                'slug' => $this->subscriber->slug,
            ]),
            'requester' => $this->whenLoaded('requester', fn (): ?array => $this->requester === null ? null : [
                'id' => $this->requester->id,
                'name' => $this->requester->name,
                'phone' => $this->requester->phone,
            ]),
            'assignee' => $this->whenLoaded('assignee', fn (): ?array => $this->assignee === null ? null : [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
                'email' => $this->assignee->email,
            ]),
            'messages' => SupportMessageResource::collection($this->whenLoaded('messages')),
            'first_response_at' => $this->first_response_at?->toIso8601String(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
