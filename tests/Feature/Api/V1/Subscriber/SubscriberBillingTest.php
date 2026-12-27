<?php

use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Models\Admin\SubscriptionInvoice;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, subscription: Subscription}
 */
function billingContext(): array
{
    $subscriber = Subscriber::factory()->active()->create([
        'name' => 'نظارات النخبة',
        'slug' => 'alnukhba-bill',
    ]);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
    ]);

    $plan = Plan::factory()->create([
        'name' => 'Professional',
        'name_ar' => 'احترافية',
        'price' => 29900,
        'branch_limit' => 5,
    ]);

    $subscription = Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 89700,
        'branch_count' => 3,
        'discount_pct' => 0,
        'billing_period' => 'monthly',
        'start_mode' => 'paid',
        'starts_at' => now()->subMonths(2),
        'renews_at' => now()->addDays(15),
    ]);

    SubscriptionInvoice::factory()->create([
        'subscriber_id' => $subscriber->id,
        'subscription_id' => $subscription->id,
        'number' => 'SUB-2026-10',
        'period_label' => 'أكتوبر 2026',
        'total_amount' => 103155,
        'status' => SubscriptionInvoiceStatus::Paid,
        'payment_method_label' => 'مدى •••• 4471',
        'card_last4' => '4471',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'subscriber', 'subscription');
}

it('shows subscription plan and invoices', function () {
    billingContext();

    $this->getJson('/api/v1/subscriber/billing/subscription')
        ->assertOk()
        ->assertJsonPath('data.subscription.plan.name_ar', 'احترافية')
        ->assertJsonPath('data.subscription.monthly_amount', 89700)
        ->assertJsonPath('data.subscription.branch_count', 3)
        ->assertJsonPath('data.invoices.0.number', 'SUB-2026-10')
        ->assertJsonPath('data.subscription.payment_method_label', 'مدى •••• 4471');

    $this->getJson('/api/v1/subscriber/settings/plan')
        ->assertOk()
        ->assertJsonPath('data.subscription.status', 'active');
});

it('requests cancellation keeping account active until renews_at', function () {
    $ctx = billingContext();

    $this->postJson('/api/v1/subscriber/billing/cancel', [
        'reason' => 'price',
    ])
        ->assertOk()
        ->assertJsonPath('data.subscription.cancel_reason', 'price')
        ->assertJsonPath('data.subscription.status', 'active');

    expect($ctx['subscription']->fresh()->cancel_requested_at)->not->toBeNull()
        ->and($ctx['subscription']->fresh()->cancels_at?->toDateString())
        ->toBe($ctx['subscription']->renews_at->toDateString());

    $this->postJson('/api/v1/subscriber/billing/cancel', [
        'reason' => 'other',
    ])->assertUnprocessable();
});
