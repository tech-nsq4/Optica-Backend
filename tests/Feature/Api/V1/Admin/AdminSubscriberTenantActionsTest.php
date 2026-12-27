<?php

use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\PlatformCredit;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{
 *     admin: Admin,
 *     subscriber: Subscriber,
 *     plan: Plan,
 *     owner: User,
 *     subscription: Subscription
 * }
 */
function tenantShopContext(array $planOverrides = [], array $subscriptionOverrides = []): array
{
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create(array_merge([
        'slug' => 'professional',
        'name' => 'Professional',
        'name_ar' => 'احترافية',
        'price' => 29900,
        'pricing' => 'flat',
        'branch_limit' => 3,
        'user_limit' => 10,
        'sms_quota' => 500,
    ], $planOverrides));

    $subscriber = Subscriber::factory()->active()->create([
        'name' => 'عيون النور',
        'slug' => 'oyoon-noor',
        'owner_name' => 'أحمد العتيبي',
        'owner_phone' => '501112233',
        'city' => 'الرياض',
    ]);

    $subscription = Subscription::query()->create(array_merge([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 29900,
        'branch_count' => 1,
        'discount_pct' => 0,
        'renews_at' => now()->addDays(20),
    ], $subscriptionOverrides));

    Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'Main',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    $ownerRole = Role::factory()->create([
        'subscriber_id' => $subscriber->id,
        'key' => 'owner',
        'name' => 'مالك',
        'is_system' => true,
        'permissions' => ['*'],
    ]);

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'أحمد العتيبي',
        'phone' => '501112233',
        'role_id' => $ownerRole->id,
        'is_active' => true,
    ]);

    return compact('admin', 'subscriber', 'plan', 'owner', 'subscription');
}

it('exports subscribers as csv for an authenticated admin', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $response = $this->post('/api/v1/admin/subscribers/export', [
        'status' => 'active',
        'q' => 'عيون',
    ]);

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $csv = $response->streamedContent();
    expect($csv)
        ->toContain('id,name,slug,status')
        ->toContain('oyoon-noor')
        ->toContain('professional');
});

it('forbids finance admins from changing plan', function () {
    $ctx = tenantShopContext();
    $finance = Admin::factory()->finance()->create();
    Sanctum::actingAs($finance, ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/plan', [
        'plan_id' => $ctx['plan']->id,
        'effective' => 'now',
    ])->assertForbidden();
});

it('changes subscriber plan effective now and writes platform audit', function () {
    $ctx = tenantShopContext();
    $newPlan = Plan::factory()->create([
        'slug' => 'enterprise',
        'price' => 49900,
        'pricing' => 'flat',
        'is_active' => true,
    ]);

    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/plan', [
        'plan_id' => $newPlan->id,
        'effective' => 'now',
    ])
        ->assertOk()
        ->assertJsonPath('data.effective', 'now')
        ->assertJsonPath('data.subscriber.plan.slug', 'enterprise')
        ->assertJsonPath('data.subscriber.subscription.monthly_amount', 49900);

    $this->assertDatabaseHas('subscriptions', [
        'id' => $ctx['subscription']->id,
        'plan_id' => $newPlan->id,
        'monthly_amount' => 49900,
    ]);

    $this->assertDatabaseHas('platform_audit_logs', [
        'admin_id' => $ctx['admin']->id,
        'action' => 'admin.subscriber.plan_changed',
    ]);
});

it('keeps current monthly amount when plan change is effective at renewal', function () {
    $ctx = tenantShopContext();
    $newPlan = Plan::factory()->create([
        'slug' => 'enterprise',
        'price' => 49900,
        'pricing' => 'flat',
    ]);

    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/plan', [
        'plan_id' => $newPlan->id,
        'effective' => 'renewal',
    ])
        ->assertOk()
        ->assertJsonPath('data.effective', 'renewal')
        ->assertJsonPath('data.subscriber.subscription.monthly_amount', 29900)
        ->assertJsonPath('data.subscriber.plan.slug', 'enterprise');
});

it('impersonates shop in read mode and returns a short-lived token', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $response = $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/impersonate', [
        'reason' => 'فحص شكوى زبون عن فاتورة',
        'mode' => 'read',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.mode', 'read')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $ctx['owner']->id)
        ->assertJsonPath('data.subscriber.slug', 'oyoon-noor');

    expect($response->json('data.token'))->not->toBeEmpty()
        ->and($response->json('data.expires_at'))->not->toBeEmpty();

    $this->assertDatabaseHas('platform_audit_logs', [
        'admin_id' => $ctx['admin']->id,
        'action' => 'admin.subscriber.impersonated',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'subscriber_id' => $ctx['subscriber']->id,
        'user_id' => $ctx['owner']->id,
        'action' => 'admin.impersonation_started',
    ]);
});

it('allows platform owner to impersonate in full mode', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/impersonate', [
        'reason' => 'تصحيح بيانات مخزون بعد بلاغ',
        'mode' => 'full',
    ])
        ->assertOk()
        ->assertJsonPath('data.mode', 'full');
});

it('forbids finance admins from impersonating', function () {
    $ctx = tenantShopContext();
    $finance = Admin::factory()->finance()->create();
    Sanctum::actingAs($finance, ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/impersonate', [
        'reason' => 'محاولة دخول غير مصرحة',
        'mode' => 'read',
    ])->assertForbidden();
});

it('requires a reason when impersonating', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/impersonate', [
        'mode' => 'read',
    ])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
});

it('sends owner password reset otp and audits the action', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/owner-reset', [
        'verification_note' => 'تحقق من هوية المالك عبر اتصال',
    ])
        ->assertOk()
        ->assertJsonPath('data.sent', true)
        ->assertJsonPath('data.owner.id', $ctx['owner']->id)
        ->assertJsonPath('data.owner.phone', '501112233');

    $this->assertDatabaseHas('platform_audit_logs', [
        'admin_id' => $ctx['admin']->id,
        'action' => 'admin.subscriber.owner_password_reset_sent',
    ]);
});

it('adds platform credit in halalas and audits it', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/credits', [
        'amount' => 15000,
        'reason' => 'تعويض انقطاع خدمة',
    ])
        ->assertCreated()
        ->assertJsonPath('data.credit.amount', 15000)
        ->assertJsonPath('data.credit.reason', 'تعويض انقطاع خدمة')
        ->assertJsonPath('data.credit.created_by_admin.id', $ctx['admin']->id);

    $this->assertDatabaseHas('platform_credits', [
        'subscriber_id' => $ctx['subscriber']->id,
        'amount' => 15000,
        'created_by_admin_id' => $ctx['admin']->id,
    ]);

    $this->assertDatabaseHas('platform_audit_logs', [
        'admin_id' => $ctx['admin']->id,
        'action' => 'admin.subscriber.credit_added',
    ]);
});

it('validates credit amount minimum', function () {
    $ctx = tenantShopContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/credits', [
        'amount' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors(['amount']);
});

it('returns usage metrics for a subscriber shop', function () {
    $ctx = tenantShopContext();

    Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => Branch::query()->where('subscriber_id', $ctx['subscriber']->id)->value('id'),
        'total' => 23000,
        'issued_at' => now(),
        'type' => 'sale',
    ]);

    NotificationLog::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'channel' => 'sms',
        'template' => 'appointment_reminder',
        'payload' => [],
        'status' => 'sent',
        'sent_at' => now(),
    ]);

    PlatformCredit::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'amount' => 5000,
        'reason' => 'bonus',
        'created_by_admin_id' => $ctx['admin']->id,
    ]);

    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->getJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/usage')
        ->assertOk()
        ->assertJsonPath('data.usage.plan.slug', 'professional')
        ->assertJsonPath('data.usage.branches.used', 1)
        ->assertJsonPath('data.usage.branches.limit', 3)
        ->assertJsonPath('data.usage.users.used', 1)
        ->assertJsonPath('data.usage.users.limit', 10)
        ->assertJsonPath('data.usage.sms.used', 1)
        ->assertJsonPath('data.usage.sms.limit', 500)
        ->assertJsonPath('data.usage.invoices_this_month', 1)
        ->assertJsonPath('data.usage.shop_sales_this_month', 23000)
        ->assertJsonPath('data.usage.credits_balance', 5000);
});

it('lists platform audit logs scoped to the subscriber', function () {
    $ctx = tenantShopContext();
    $other = Subscriber::factory()->active()->create();

    PlatformAuditLog::query()->create([
        'admin_id' => $ctx['admin']->id,
        'action' => 'admin.subscriber.credit_added',
        'meta' => ['subscriber_id' => $ctx['subscriber']->id, 'amount' => 100],
        'created_at' => now(),
    ]);

    PlatformAuditLog::query()->create([
        'admin_id' => $ctx['admin']->id,
        'action' => 'admin.subscriber.credit_added',
        'meta' => ['subscriber_id' => $other->id, 'amount' => 200],
        'created_at' => now(),
    ]);

    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->getJson('/api/v1/admin/subscribers/'.$ctx['subscriber']->id.'/audit-logs')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.audit_logs.0.action', 'admin.subscriber.credit_added')
        ->assertJsonPath('data.audit_logs.0.meta.subscriber_id', $ctx['subscriber']->id)
        ->assertJsonPath('data.audit_logs.0.admin.id', $ctx['admin']->id);
});
