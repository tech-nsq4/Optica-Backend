<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Admin\SubscriptionInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SubscriptionInvoice
 */
class SubscriptionInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'subscriber' => $this->whenLoaded('subscriber', fn () => [
                'id' => $this->subscriber?->id,
                'name' => $this->subscriber?->name,
                'slug' => $this->subscriber?->slug,
            ]),
            'period' => [
                'start' => $this->period_start?->toDateString(),
                'end' => $this->period_end?->toDateString(),
                'label' => $this->period_label,
            ],
            'pretax_amount' => $this->pretax_amount,
            'tax_amount' => $this->tax_amount,
            'total_amount' => $this->total_amount,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'payment_method_label' => $this->payment_method_label,
            'card_last4' => $this->card_last4,
            'status' => $this->status?->value,
            'attempt_count' => $this->attempt_count,
            'max_attempts' => $this->max_attempts,
            'failure_reason' => $this->failure_reason,
            'overdue_days' => $this->overdueDays(),
            'can_retry' => $this->canRetry(),
            'payment_link_url' => $this->payment_link_url,
            'due_at' => $this->due_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'last_attempt_at' => $this->last_attempt_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
