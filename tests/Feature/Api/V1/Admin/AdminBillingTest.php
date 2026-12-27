<?php

use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Models\Admin\Admin;
use App\Models\Admin\Coupon;
use App\Models\Admin\PlatformCredit;
use App\Models\Admin\SubscriptionInvoice;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to admin billing', function () {
    $this->getJson('/api/v1/admin/billing')->assertUnauthorized();
    $this->getJson('/api/v1/admin/billing/invoices')->assertUnauthorized();
    $this->getJson('/api/v1/admin/coupons')->assertUnauthorized();
});

it('returns billing summary kpis for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    $subscriber = Subscriber::factory()->active()->create();

    SubscriptionInvoice::factory()->create([
        'subscriber_id' => $subscriber->id,
        'status' => SubscriptionInvoiceStatus::Paid,
        'total_amount' => 320850,
        'paid_at' => now(),
        'period_start' => now()->startOfMonth()->toDateString(),
        'period_end' => now()->endOfMonth()->toDateString(),
    ]);

    SubscriptionInvoice::factory()->failed()->create([
        'subscriber_id' => $subscriber->id,
        'total_amount' => 28635,
    ]);

    PlatformCredit::query()->create([
        'subscriber_id' => $subscriber->id,
        'amount' => 15000,
        'reason' => 'goodwill',
        'created_by_admin_id' => $admin->id,
    ]);

    $plan = Plan::factory()->create();
    Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 171900,
        'branch_count' => 1,
        'renews_at' => now()->addDays(10),
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/billing')
        ->assertOk()
        ->assertJsonPath('data.collected_this_month.amount', 320850)
        ->assertJsonPath('data.failed_payments_count', 1)
        ->assertJsonPath('data.credits_granted.amount', 15000)
        ->assertJsonPath('data.pending_renewals.subscribers_count', 1)
        ->assertJsonPath('data.pending_renewals.amount', 171900);
});

it('lists subscription invoices with subscriber details', function () {
    $admin = Admin::factory()->create();
    $subscriber = Subscriber::factory()->create(['name' => 'عيون الخليج', 'slug' => 'uyoon']);

    SubscriptionInvoice::factory()->create([
        'subscriber_id' => $subscriber->id,
        'number' => 'SUB-2026-11-0001',
        'pretax_amount' => 279000,
        'tax_amount' => 41850,
        'total_amount' => 320850,
        'status' => SubscriptionInvoiceStatus::Paid,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/billing/invoices')
        ->assertOk()
        ->assertJsonPath('data.invoices.0.number', 'SUB-2026-11-0001')
        ->assertJsonPath('data.invoices.0.subscriber.slug', 'uyoon')
        ->assertJsonPath('data.invoices.0.pretax_amount', 279000)
        ->assertJsonPath('meta.total', 1);
});

it('lists failed payments and retries a failed invoice without touching subscriber plans', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(['price' => 24900]);
    $subscriber = Subscriber::factory()->active()->create(['name' => 'لمسة نظر']);

    $subscription = Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'past_due',
        'monthly_amount' => 24900,
        'branch_count' => 1,
    ]);

    $invoice = SubscriptionInvoice::factory()->failed()->create([
        'subscriber_id' => $subscriber->id,
        'subscription_id' => $subscription->id,
        'number' => 'SUB-2026-11-0005',
        'total_amount' => 28635,
        'attempt_count' => 2,
        'due_at' => now()->subDays(9),
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/billing/failed-payments')
        ->assertOk()
        ->assertJsonPath('data.failed_payments.0.number', 'SUB-2026-11-0005')
        ->assertJsonPath('data.failed_payments.0.can_retry', true)
        ->assertJsonPath('data.failed_payments.0.overdue_days', 9);

    $this->postJson('/api/v1/admin/billing/invoices/'.$invoice->id.'/retry')
        ->assertOk()
        ->assertJsonPath('data.invoice.status', 'paid')
        ->assertJsonPath('data.invoice.attempt_count', 3);

    expect($subscription->fresh()->monthly_amount)->toBe(24900)
        ->and($plan->fresh()->price)->toBe(24900)
        ->and($invoice->fresh()->status)->toBe(SubscriptionInvoiceStatus::Paid);

    $this->assertDatabaseHas('subscription_payments', [
        'subscription_invoice_id' => $invoice->id,
        'status' => 'succeeded',
        'amount' => 28635,
    ]);
});

it('creates a payment link for a failed invoice', function () {
    $admin = Admin::factory()->create();
    $invoice = SubscriptionInvoice::factory()->failed()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/billing/invoices/'.$invoice->id.'/payment-link')
        ->assertOk()
        ->assertJsonPath('data.invoice.id', $invoice->id);

    expect($invoice->fresh()->payment_link_url)->not->toBeNull()
        ->and($invoice->fresh()->payment_link_url)->toContain('/pay/subscription/'.$invoice->id);
});

it('lists and creates coupons', function () {
    $admin = Admin::factory()->create();
    Coupon::factory()->create(['code' => 'OPTIC2026', 'used_count' => 4, 'usage_limit' => 50]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/coupons')
        ->assertOk()
        ->assertJsonPath('data.coupons.0.code', 'OPTIC2026')
        ->assertJsonPath('data.coupons.0.used_count', 4);

    $this->postJson('/api/v1/admin/coupons', [
        'code' => 'nasaq15',
        'discount_type' => 'percent',
        'discount_value' => 15,
        'duration' => 'first_month',
        'usage_limit' => 30,
    ])
        ->assertCreated()
        ->assertJsonPath('data.coupon.code', 'NASAQ15')
        ->assertJsonPath('data.coupon.discount_value', 15)
        ->assertJsonPath('data.coupon.duration', 'first_month');

    $this->assertDatabaseHas('coupons', [
        'code' => 'NASAQ15',
        'created_by_admin_id' => $admin->id,
    ]);
});

it('rejects retry for paid invoices', function () {
    $admin = Admin::factory()->create();
    $invoice = SubscriptionInvoice::factory()->create([
        'status' => SubscriptionInvoiceStatus::Paid,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/billing/invoices/'.$invoice->id.'/retry')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['invoice']);
});
