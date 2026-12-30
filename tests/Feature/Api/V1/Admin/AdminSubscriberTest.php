<?php

use App\Enums\Shared\SubscriberStatus;
use App\Models\Admin\Admin;
use App\Models\Shared\Area;
use App\Models\Shared\City;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to admin subscribers', function () {
    $this->getJson('/api/v1/admin/subscribers')->assertUnauthorized();
    $this->postJson('/api/v1/admin/subscribers', [])->assertUnauthorized();
});

it('lists subscribers with filters for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(['slug' => 'professional', 'name' => 'Professional', 'name_ar' => 'احترافية']);

    $trial = Subscriber::factory()->create([
        'name' => 'Trial Shop',
        'slug' => 'trial-shop',
        'status' => SubscriberStatus::Trial,
        'owner_phone' => '501112233',
        'city' => 'Riyadh',
    ]);

    Subscription::query()->create([
        'subscriber_id' => $trial->id,
        'plan_id' => $plan->id,
        'status' => 'trial',
        'monthly_amount' => 29900,
        'branch_count' => 1,
    ]);

    Branch::query()->create([
        'subscriber_id' => $trial->id,
        'code' => 'B1',
        'name' => 'Main',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    Subscriber::factory()->suspended()->create([
        'name' => 'Suspended Shop',
        'slug' => 'suspended-shop',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/subscribers?status=trial&q=Trial')
        ->assertOk()
        ->assertJsonPath('message', 'Subscribers retrieved successfully.')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.subscribers.0.slug', 'trial-shop')
        ->assertJsonPath('data.subscribers.0.plan.slug', 'professional')
        ->assertJsonPath('data.subscribers.0.branches_count', 1)
        ->assertJsonPath('meta.status_counts.trial', 1)
        ->assertJsonPath('meta.status_counts.suspended', 0)
        ->assertJsonPath('meta.status_counts.all', 1);
});

it('returns status counts ignoring the status filter for tenants segments', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(['slug' => 'basic', 'name_ar' => 'أساسية']);

    Subscriber::factory()->active()->create(['name' => 'Active One']);
    Subscriber::factory()->create(['name' => 'Trial One', 'status' => SubscriberStatus::Trial]);
    Subscriber::factory()->create(['name' => 'Overdue One', 'status' => SubscriberStatus::PastDue]);
    Subscriber::factory()->suspended()->create(['name' => 'Suspended One']);

    foreach (Subscriber::query()->get() as $subscriber) {
        Subscription::query()->create([
            'subscriber_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'status' => $subscriber->status->value,
            'monthly_amount' => 24900,
            'branch_count' => 1,
            'renews_at' => $subscriber->status === SubscriberStatus::PastDue ? now()->subDays(9) : null,
        ]);
    }

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/subscribers?status=trial')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('meta.status_counts.all', 4)
        ->assertJsonPath('meta.status_counts.active', 1)
        ->assertJsonPath('meta.status_counts.trial', 1)
        ->assertJsonPath('meta.status_counts.overdue', 1)
        ->assertJsonPath('meta.status_counts.suspended', 1);
});

it('includes past_due_days for overdue subscribers', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(['slug' => 'basic']);

    $subscriber = Subscriber::factory()->create([
        'name' => 'Late Shop',
        'slug' => 'late-shop',
        'status' => SubscriberStatus::PastDue,
    ]);

    Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'past_due',
        'monthly_amount' => 24900,
        'branch_count' => 1,
        'renews_at' => now()->subDays(9)->startOfDay(),
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/subscribers?status=overdue')
        ->assertOk()
        ->assertJsonPath('data.subscribers.0.slug', 'late-shop')
        ->assertJsonPath('data.subscribers.0.status', 'past_due')
        ->assertJsonPath('data.subscribers.0.past_due_days', 9);
});

it('creates a subscriber with trial subscription and main branch', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create([
        'slug' => 'professional',
        'price' => 29900,
        'pricing' => 'per_branch',
    ]);
    $city = City::factory()->create(['name_ar' => 'الرياض', 'slug' => 'riyadh']);
    $area = Area::factory()->create(['city_id' => $city->id, 'slug' => 'olaya', 'name_ar' => 'العليا']);

    Sanctum::actingAs($admin, ['admin']);

    $response = $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'رؤية النور',
        'name_en' => 'Noor Vision',
        'slug' => 'noor-vision',
        'city_id' => $city->id,
        'area_id' => $area->id,
        'owner_name' => 'أحمد العتيبي',
        'owner_phone' => '501112233',
        'owner_email' => 'owner@noor-vision.test',
        'plan_id' => $plan->id,
        'branch_count' => 2,
        'start_mode' => 'trial_14',
        'discount_pct' => 10,
        'billing_period' => 'monthly',
    ]);

    $response->assertCreated()
        ->assertJsonPath('message', 'Subscriber created successfully.')
        ->assertJsonPath('data.subscriber.slug', 'noor-vision')
        ->assertJsonPath('data.subscriber.status', 'trial')
        ->assertJsonPath('data.subscriber.subscription.branch_count', 2)
        ->assertJsonPath('data.subscriber.subscription.monthly_amount', 53820)
        ->assertJsonPath('data.subscriber.branches.0.code', 'B1');

    $this->assertDatabaseHas('subscribers', [
        'slug' => 'noor-vision',
        'status' => 'trial',
    ]);

    $this->assertDatabaseHas('subscriptions', [
        'plan_id' => $plan->id,
        'branch_count' => 2,
        'created_by_admin_id' => $admin->id,
    ]);

    $this->assertDatabaseHas('branches', [
        'code' => 'B1',
        'name' => 'Main Branch',
    ]);
});

it('accepts the super admin store form aliases and seeds the sample catalog', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create();
    $city = City::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'محل الكتالوج',
        'slug' => 'catalog-shop',
        'city_id' => $city->id,
        'owner_name' => 'مالك الكتالوج',
        'owner_phone' => '509990001',
        'owner_password' => 'Secret123',
        'owner_password_confirmation' => 'Secret123',
        'plan_id' => $plan->id,
        'trial_days' => 7,
        'setup_products' => true,
        'send_welcome' => true,
    ])
        ->assertCreated()
        ->assertJsonPath('data.subscriber.slug', 'catalog-shop')
        ->assertJsonPath('data.subscriber.status', 'trial');

    $this->assertDatabaseHas('products', [
        'sku' => 'FR-SAMPLE-1',
    ]);
    $this->assertDatabaseHas('notifications_log', [
        'template' => 'owner_welcome',
        'status' => 'pending',
    ]);
});

it('creates a subscriber owner who can log in with the admin-provided password', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(['slug' => 'starter']);
    $city = City::factory()->create(['slug' => 'riyadh']);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'بصريات الشروق',
        'slug' => 'shorouq-optics',
        'city_id' => $city->id,
        'owner_name' => 'خالد الشمري',
        'owner_phone' => '507654321',
        'owner_password' => 'Secret123',
        'owner_password_confirmation' => 'Secret123',
        'owner_must_change_password' => false,
        'plan_id' => $plan->id,
    ])->assertCreated();

    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '507654321',
        'password' => 'Secret123',
        'slug' => 'shorouq-optics',
    ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', false);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '507654321',
        'password' => 'password',
        'slug' => 'shorouq-optics',
    ])->assertUnprocessable();
});

it('rejects a weak or unconfirmed owner password', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create();
    $city = City::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'محل ضعيف',
        'city_id' => $city->id,
        'owner_name' => 'مالك المحل',
        'owner_phone' => '501231234',
        'owner_password' => 'short',
        'owner_password_confirmation' => 'different',
        'plan_id' => $plan->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['owner_password']);
});

it('validates required fields when creating a subscriber', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'owner_name', 'owner_phone', 'plan_id', 'city_id']);
});

it('shows a subscriber for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(['slug' => 'basic']);
    $subscriber = Subscriber::factory()->create(['slug' => 'show-me']);

    Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'trial',
        'monthly_amount' => 24900,
        'branch_count' => 1,
    ]);

    Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'Main Branch',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/subscribers/'.$subscriber->id)
        ->assertOk()
        ->assertJsonPath('message', 'Subscriber retrieved successfully.')
        ->assertJsonPath('data.subscriber.id', $subscriber->id)
        ->assertJsonPath('data.subscriber.slug', 'show-me')
        ->assertJsonPath('data.subscriber.plan.slug', 'basic')
        ->assertJsonCount(1, 'data.subscriber.branches');
});

it('returns not found for a missing subscriber', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/subscribers/999999')->assertNotFound();
});

it('updates a subscriber organization fields', function () {
    $admin = Admin::factory()->create();
    $riyadh = City::factory()->create(['slug' => 'riyadh', 'name_ar' => 'الرياض']);
    $jeddah = City::factory()->create(['slug' => 'jeddah', 'name_ar' => 'جدة']);
    $subscriber = Subscriber::factory()->create([
        'name' => 'Old Name',
        'slug' => 'old-name',
        'city' => 'الرياض',
        'city_id' => $riyadh->id,
        'owner_name' => 'Old Owner',
        'owner_phone' => '501112233',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->putJson('/api/v1/admin/subscribers/'.$subscriber->id, [
        'name' => 'New Shop Name',
        'city_id' => $jeddah->id,
        'area_id' => null,
        'owner_name' => 'New Owner',
        'owner_phone' => '509998877',
    ])
        ->assertOk()
        ->assertJsonPath('data.subscriber.name', 'New Shop Name')
        ->assertJsonPath('data.subscriber.city', 'جدة')
        ->assertJsonPath('data.subscriber.city_id', $jeddah->id)
        ->assertJsonPath('data.subscriber.owner.name', 'New Owner')
        ->assertJsonPath('data.subscriber.owner.phone', '509998877');
});

it('changes subscriber status and syncs subscription status', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create();
    $subscriber = Subscriber::factory()->active()->create();

    Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 24900,
        'branch_count' => 1,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$subscriber->id.'/status', [
        'status' => 'suspended',
        'reason' => 'non_payment',
    ])
        ->assertOk()
        ->assertJsonPath('data.subscriber.status', 'suspended')
        ->assertJsonPath('data.subscriber.suspend_reason', 'non_payment')
        ->assertJsonPath('data.subscriber.subscription.status', 'suspended');

    expect($subscriber->fresh()->suspended_at)->not->toBeNull();

    $this->postJson('/api/v1/admin/subscribers/'.$subscriber->id.'/status', [
        'status' => 'active',
    ])
        ->assertOk()
        ->assertJsonPath('data.subscriber.status', 'active')
        ->assertJsonPath('data.subscriber.suspend_reason', null);

    expect($subscriber->fresh()->suspended_at)->toBeNull();
});

it('requires a reason when suspending a subscriber', function () {
    $admin = Admin::factory()->create();
    $subscriber = Subscriber::factory()->active()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$subscriber->id.'/status', [
        'status' => 'suspended',
    ])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
});

it('soft deletes a subscriber with related subscription and branches', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create();
    $subscriber = Subscriber::factory()->create(['slug' => 'to-delete']);

    $subscription = Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'trial',
        'monthly_amount' => 24900,
        'branch_count' => 1,
    ]);

    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'Main',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->deleteJson('/api/v1/admin/subscribers/'.$subscriber->id)
        ->assertOk()
        ->assertJsonPath('message', 'Subscriber deleted successfully.');

    expect(Subscriber::query()->find($subscriber->id))->toBeNull()
        ->and(Subscriber::withTrashed()->find($subscriber->id)?->trashed())->toBeTrue()
        ->and(Subscription::withTrashed()->find($subscription->id)?->trashed())->toBeTrue()
        ->and(Branch::withTrashed()->find($branch->id)?->trashed())->toBeTrue();

    $this->getJson('/api/v1/admin/subscribers/'.$subscriber->id)->assertNotFound();
});
