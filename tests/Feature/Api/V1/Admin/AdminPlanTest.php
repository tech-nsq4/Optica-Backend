<?php

use App\Enums\Shared\PlanPricing;
use App\Enums\Shared\SubscriberStatus;
use App\Models\Admin\Admin;
use App\Models\Shared\City;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to admin plans', function () {
    $this->getJson('/api/v1/admin/plans')->assertUnauthorized();
    $this->postJson('/api/v1/admin/plans', [])->assertUnauthorized();
});

it('lists plans with subscriber counts for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    $basic = Plan::factory()->create([
        'name' => 'Basic',
        'name_ar' => 'أساسية',
        'slug' => 'basic',
        'price' => 24900,
        'pricing' => PlanPricing::Flat,
        'sort' => 1,
    ]);
    $pro = Plan::factory()->create([
        'name' => 'Professional',
        'name_ar' => 'احترافية',
        'slug' => 'professional',
        'price' => 29900,
        'pricing' => PlanPricing::PerBranch,
        'sort' => 2,
    ]);

    $active = Subscriber::factory()->active()->create();
    $trial = Subscriber::factory()->create(['status' => SubscriberStatus::Trial]);

    Subscription::query()->create([
        'subscriber_id' => $active->id,
        'plan_id' => $basic->id,
        'status' => 'active',
        'monthly_amount' => 24900,
        'branch_count' => 1,
    ]);

    Subscription::query()->create([
        'subscriber_id' => $trial->id,
        'plan_id' => $basic->id,
        'status' => 'trial',
        'monthly_amount' => 24900,
        'branch_count' => 1,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/plans')
        ->assertOk()
        ->assertJsonPath('message', 'Plans retrieved successfully.')
        ->assertJsonPath('data.plans.0.slug', 'basic')
        ->assertJsonPath('data.plans.0.subscribers.total', 2)
        ->assertJsonPath('data.plans.0.subscribers.active', 1)
        ->assertJsonPath('data.plans.0.subscribers.trial', 1)
        ->assertJsonPath('data.plans.1.slug', 'professional')
        ->assertJsonPath('data.plans.1.subscribers.total', 0);

    expect($pro->exists)->toBeTrue();
});

it('creates a plan for an authenticated admin', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/plans', [
        'name' => 'Starter',
        'name_ar' => 'ابتدائية',
        'slug' => 'starter',
        'price' => 19900,
        'pricing' => 'flat',
        'branch_limit' => 1,
        'user_limit' => 2,
        'sms_quota' => 100,
        'features' => [
            'pos' => true,
            'zatca' => true,
            'lab_orders' => false,
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.plan.slug', 'starter')
        ->assertJsonPath('data.plan.price', 19900)
        ->assertJsonPath('data.plan.pricing', 'flat')
        ->assertJsonPath('data.plan.features.pos', true);

    $this->assertDatabaseHas('plans', [
        'slug' => 'starter',
        'price' => 19900,
    ]);
});

it('updates plan catalog without changing existing subscriber monthly amounts', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create([
        'slug' => 'professional',
        'price' => 29900,
        'pricing' => PlanPricing::PerBranch,
        'branch_limit' => 5,
    ]);

    $subscriber = Subscriber::factory()->active()->create();

    $subscription = Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 59800,
        'branch_count' => 2,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->putJson('/api/v1/admin/plans/'.$plan->id, [
        'price' => 34900,
        'branch_limit' => 6,
        'name_ar' => 'احترافية بلس',
    ])
        ->assertOk()
        ->assertJsonPath('data.plan.price', 34900)
        ->assertJsonPath('data.plan.branch_limit', 6)
        ->assertJsonPath('data.plan.name_ar', 'احترافية بلس')
        ->assertJsonPath('data.plan.subscribers.total', 1);

    expect($subscription->fresh()->monthly_amount)->toBe(59800)
        ->and($subscription->fresh()->plan_id)->toBe($plan->id)
        ->and($plan->fresh()->price)->toBe(34900);
});

it('keeps subscriber create bound to the updated plan price for new shops only', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create([
        'slug' => 'professional',
        'price' => 29900,
        'pricing' => PlanPricing::PerBranch,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->putJson('/api/v1/admin/plans/'.$plan->id, [
        'price' => 35000,
    ])->assertOk();

    $city = City::factory()->create(['slug' => 'riyadh', 'name_ar' => 'الرياض']);

    $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'محل جديد',
        'slug' => 'new-shop',
        'city_id' => $city->id,
        'owner_name' => 'أحمد',
        'owner_phone' => '501112233',
        'plan_id' => $plan->id,
        'branch_count' => 2,
        'start_mode' => 'paid',
        'discount_pct' => 0,
        'billing_period' => 'monthly',
    ])
        ->assertCreated()
        ->assertJsonPath('data.subscriber.subscription.monthly_amount', 70000);
});

it('validates required fields when creating a plan', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/plans', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'name_ar', 'price', 'pricing']);
});
