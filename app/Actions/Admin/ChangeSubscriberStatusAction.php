<?php

namespace App\Actions\Admin;

use App\Enums\Shared\SubscriberStatus;
use App\Enums\Shared\SubscriptionStatus;
use App\Models\Subscriber\Subscriber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeSubscriberStatusAction
{
    /**
     * @param  array{status: string, reason?: string|null}  $data
     */
    public function handle(Subscriber $subscriber, array $data): Subscriber
    {
        $status = SubscriberStatus::from((string) $data['status']);
        $reason = filled($data['reason'] ?? null) ? (string) $data['reason'] : null;

        if ($status === SubscriberStatus::Suspended && $reason === null) {
            throw ValidationException::withMessages([
                'reason' => ['A reason is required when suspending a subscriber.'],
            ]);
        }

        return DB::transaction(function () use ($subscriber, $status, $reason): Subscriber {
            $subscriber->status = $status;

            if ($status === SubscriberStatus::Suspended) {
                $subscriber->suspended_at = now();
                $subscriber->suspend_reason = $reason;
            } else {
                $subscriber->suspended_at = null;
                $subscriber->suspend_reason = null;
            }

            if ($status === SubscriberStatus::Cancelled) {
                $subscriber->trial_ends_at = null;
            }

            $subscriber->save();

            $subscription = $subscriber->subscription()->first();
            if ($subscription !== null) {
                $subscriptionStatus = SubscriptionStatus::tryFrom($status->value);
                if ($subscriptionStatus !== null) {
                    $subscription->status = $subscriptionStatus;
                    $subscription->save();
                }
            }

            return $subscriber->fresh(['subscription.plan', 'branches'])?->loadCount('branches')
                ?? $subscriber->load(['subscription.plan', 'branches'])->loadCount('branches');
        });
    }
}
