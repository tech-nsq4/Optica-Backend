<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, cashier: User, owner: User, product: Product}
 */
function finePermContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    app(RoleService::class)->ensureDefaults($subscriber);

    $cashierRole = Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'cashier')->firstOrFail();
    $ownerRole = Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->firstOrFail();

    $cashier = User::factory()->forSubscriber($subscriber)->create([
        'role_id' => $cashierRole->id,
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'role_id' => $ownerRole->id,
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    $category = Category::query()->firstOrCreate(
        ['subscriber_id' => $subscriber->id, 'slug' => 'frame'],
        ['name' => 'Frames', 'name_ar' => 'إطارات', 'requires_brand' => true, 'track_stock_default' => true],
    );

    $product = Product::factory()->create([
        'subscriber_id' => $subscriber->id,
        'category_id' => $category->id,
        'price' => 100000,
        'cost' => 40000,
        'name' => 'إطار اختبار',
        'is_active' => true,
        'track_stock' => false,
        'vat_category' => VatCategory::Zero,
    ]);

    return compact('subscriber', 'branch', 'cashier', 'owner', 'product');
}

it('hides product cost from cashiers without inventory.view_cost', function () {
    $ctx = finePermContext();
    Sanctum::actingAs($ctx['cashier'], ['subscriber']);

    $this->getJson('/api/v1/subscriber/products/'.$ctx['product']->id)
        ->assertOk()
        ->assertJsonPath('data.product.price', 100000)
        ->assertJsonPath('data.product.cost', null);
});

it('shows product cost to owners', function () {
    $ctx = finePermContext();
    Sanctum::actingAs($ctx['owner'], ['subscriber']);

    $this->getJson('/api/v1/subscriber/products/'.$ctx['product']->id)
        ->assertOk()
        ->assertJsonPath('data.product.cost', 40000);
});

it('hides full national id without customers.view_pii', function () {
    $ctx = finePermContext();
    $customer = Customer::factory()->forSubscriber($ctx['subscriber'])->create([
        'national_id' => '1098765432',
    ]);

    Sanctum::actingAs($ctx['cashier'], ['subscriber']);

    $this->getJson('/api/v1/subscriber/customers/'.$customer->id)
        ->assertOk()
        ->assertJsonPath('data.customer.national_id', null)
        ->assertJsonPath('data.customer.national_id_masked', fn ($v) => filled($v));
});

it('rejects cashier discounts above role limit without override', function () {
    $ctx = finePermContext();
    Sanctum::actingAs($ctx['cashier'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'lines' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
        'discount' => 20000,
        'payments' => [['method' => 'cash', 'amount' => 80000]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['discount']);
});

it('allows owner discount override above cashier limit', function () {
    $ctx = finePermContext();
    Sanctum::actingAs($ctx['owner'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'lines' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
        'discount' => 20000,
        'payments' => [['method' => 'cash', 'amount' => 80000]],
    ])->assertCreated();
});

it('forbids cashier from managing labs', function () {
    $ctx = finePermContext();
    Sanctum::actingAs($ctx['cashier'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/labs', [
        'name' => 'معمل جديد',
        'phone' => '551234567',
    ])->assertForbidden();
});
