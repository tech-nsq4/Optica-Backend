<?php

namespace App\Services\Subscriber;

use App\Enums\Shared\SubscriptionStatus;
use App\Models\Admin\SubscriptionInvoice;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingService
{
    /**
     * @return array<string, mixed>
     */
    public function show(User $user): array
    {
        return $this->subscriptionPayload($this->subscriberOrFail($user));
    }

    /**
     * @param  array{reason?: string|null}  $data
     * @return array<string, mixed>
     */
    public function cancel(User $user, array $data): array
    {
        $subscriber = $this->subscriberOrFail($user);

        /** @var Subscription|null $subscription */
        $subscription = $subscriber->subscription()->with('plan')->first();

        if ($subscription === null) {
            throw ValidationException::withMessages([
                'subscription' => ['No active subscription found.'],
            ]);
        }

        if ($subscription->cancel_requested_at !== null) {
            throw ValidationException::withMessages([
                'subscription' => ['Cancellation already requested.'],
            ]);
        }

        if (in_array($subscription->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::Suspended], true)) {
            throw ValidationException::withMessages([
                'subscription' => ['Subscription cannot be cancelled in its current status.'],
            ]);
        }

        $cancelsAt = $subscription->renews_at
            ?? $subscription->trial_ends_at
            ?? now()->addMonth();

        DB::transaction(function () use ($subscription, $data, $cancelsAt): void {
            $subscription->forceFill([
                'cancel_requested_at' => now(),
                'cancels_at' => $cancelsAt,
                'cancel_reason' => $data['reason'] ?? null,
            ])->save();
        });

        return $this->subscriptionPayload($subscriber->fresh() ?? $subscriber);
    }

    /**
     * @return array<string, mixed>
     */
    public function subscriptionPayload(Subscriber $subscriber): array
    {
        $subscription = $subscriber->subscription()->with('plan')->first();

        $invoices = SubscriptionInvoice::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(static fn (SubscriptionInvoice $invoice): array => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'period_label' => $invoice->period_label,
                'period_start' => optional($invoice->period_start)?->toDateString(),
                'period_end' => optional($invoice->period_end)?->toDateString(),
                'total_amount' => $invoice->total_amount,
                'currency' => $invoice->currency,
                'status' => $invoice->status?->value ?? $invoice->status,
                'payment_method_label' => $invoice->payment_method_label,
                'card_last4' => $invoice->card_last4,
                'paid_at' => optional($invoice->paid_at)?->toIso8601String(),
            ])
            ->values()
            ->all();

        if ($subscription === null) {
            return [
                'subscription' => null,
                'invoices' => $invoices,
            ];
        }

        $plan = $subscription->plan;
        $paymentLabel = null;
        $latestPaid = collect($invoices)->firstWhere('status', 'paid');
        if (is_array($latestPaid)) {
            $paymentLabel = $latestPaid['payment_method_label']
                ?? ($latestPaid['card_last4'] ? '•••• '.$latestPaid['card_last4'] : null);
        }

        return [
            'subscription' => [
                'id' => $subscription->id,
                'status' => $subscription->status->value,
                'billing_period' => $subscription->billing_period,
                'monthly_amount' => $subscription->monthly_amount,
                'branch_count' => $subscription->branch_count,
                'discount_pct' => (float) $subscription->discount_pct,
                'starts_at' => optional($subscription->starts_at)?->toIso8601String(),
                'renews_at' => optional($subscription->renews_at)?->toIso8601String(),
                'trial_ends_at' => optional($subscription->trial_ends_at)?->toIso8601String(),
                'cancel_requested_at' => optional($subscription->cancel_requested_at)?->toIso8601String(),
                'cancels_at' => optional($subscription->cancels_at)?->toIso8601String(),
                'cancel_reason' => $subscription->cancel_reason,
                'payment_method_label' => $paymentLabel,
                'plan' => $plan === null ? null : [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'name_ar' => $plan->name_ar,
                    'slug' => $plan->slug,
                    'price' => $plan->price,
                    'branch_limit' => $plan->branch_limit,
                    'user_limit' => $plan->user_limit,
                    'sms_quota' => $plan->sms_quota,
                ],
            ],
            'invoices' => $invoices,
        ];
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
