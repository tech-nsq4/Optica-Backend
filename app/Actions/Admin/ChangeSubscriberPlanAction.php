<?php

namespace App\Actions\Admin;

use App\Enums\Shared\PlanPricing;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Subscriber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeSubscriberPlanAction
{
    /**
     * @param  array{plan_id: int, effective?: string|null}  $data
     * @return array{subscriber: Subscriber, effective: string}
     */
    public function handle(
        Subscriber $subscriber,
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $effective = (string) ($data['effective'] ?? 'now');
        if (! in_array($effective, ['now', 'renewal'], true)) {
            throw ValidationException::withMessages([
                'effective' => ['Effective must be now or renewal.'],
            ]);
        }

        /** @var Plan $plan */
        $plan = Plan::query()
            ->whereKey((int) $data['plan_id'])
            ->where('is_active', true)
            ->firstOrFail();

        return DB::transaction(function () use ($subscriber, $plan, $effective, $admin, $ipAddress, $userAgent): array {
            $subscription = $subscriber->subscription()->lockForUpdate()->first();

            if ($subscription === null) {
                throw ValidationException::withMessages([
                    'subscription' => ['Subscriber has no active subscription record.'],
                ]);
            }

            $before = [
                'plan_id' => $subscription->plan_id,
                'monthly_amount' => $subscription->monthly_amount,
            ];

            $branchCount = max(1, (int) $subscription->branch_count);
            $monthlyAmount = $this->calculateMonthlyAmount(
                $plan,
                $branchCount,
                (float) $subscription->discount_pct,
            );

            if ($effective === 'now') {
                $subscription->forceFill([
                    'plan_id' => $plan->id,
                    'monthly_amount' => $monthlyAmount,
                ])->save();
            } else {
                // Apply at next renewal window: keep charge until renews_at, switch plan identity for upcoming cycle.
                $subscription->forceFill([
                    'plan_id' => $plan->id,
                    'monthly_amount' => $subscription->renews_at !== null && $subscription->renews_at->isFuture()
                        ? $subscription->monthly_amount
                        : $monthlyAmount,
                ])->save();
            }

            PlatformAuditLog::query()->create([
                'admin_id' => $admin->id,
                'action' => 'admin.subscriber.plan_changed',
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'meta' => [
                    'subscriber_id' => $subscriber->id,
                    'effective' => $effective,
                    'before' => $before,
                    'after' => [
                        'plan_id' => $plan->id,
                        'monthly_amount' => $subscription->monthly_amount,
                    ],
                ],
                'created_at' => now(),
            ]);

            $fresh = $subscriber->fresh(['subscription.plan', 'branches', 'cityLocation', 'area'])
                ?->loadCount('branches')
                ?? $subscriber->load(['subscription.plan', 'branches', 'cityLocation', 'area'])->loadCount('branches');

            return [
                'subscriber' => $fresh,
                'effective' => $effective,
            ];
        });
    }

    private function calculateMonthlyAmount(Plan $plan, int $branchCount, float $discountPct): int
    {
        $base = $plan->pricing === PlanPricing::PerBranch
            ? $plan->price * $branchCount
            : $plan->price;

        if ($discountPct <= 0) {
            return (int) $base;
        }

        return max(0, $base - (int) round($base * ($discountPct / 100)));
    }
}
