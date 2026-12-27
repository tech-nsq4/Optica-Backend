<?php

use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\OrderItem;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\SaleHold;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, frameId: int, product: Product}
 */
function posContext(): array
{
    $subscriber = Subscriber::factory()->active()->create([
        'name' => 'Noor Vision',
        'vat_number' => '300000000000003',
    ]);
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    $frameId = (int) $subscriber->categories()->where('slug', 'frame')->value('id');

    Sanctum::actingAs($user, ['subscriber']);

    $create = test()->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'كلوب ماستر',
        'brand_name' => 'Ray-Ban',
        'sku' => 'FR-RB5154',
        'price' => 69000,
        'cost' => 38000,
        'min_stock' => 1,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 9],
        ],
    ])->assertCreated();

    $product = Product::query()->findOrFail($create->json('data.product.id'));

    return compact('user', 'branch', 'frameId', 'product');
}

it('searches pos products and customers for the shop only', function () {
    ['user' => $user, 'branch' => $branch, 'product' => $product] = posContext();

    Customer::factory()->forSubscriber($user->subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);
    Customer::factory()->create(['name' => 'Other Shop Customer', 'phone' => '559999999']);

    $this->getJson('/api/v1/subscriber/pos/products?q=كلوب&branch_id='.$branch->id)
        ->assertOk()
        ->assertJsonPath('data.products.0.id', $product->id)
        ->assertJsonPath('data.products.0.branch_qty', 9);

    $this->getJson('/api/v1/subscriber/pos/customers?q=551234871')
        ->assertOk()
        ->assertJsonCount(1, 'data.customers')
        ->assertJsonPath('data.customers.0.phone', '551234871');
});

it('creates a cash sale, deducts stock, and is idempotent', function () {
    ['branch' => $branch, 'product' => $product] = posContext();
    $key = (string) Str::uuid();

    $payload = [
        'idempotency_key' => $key,
        'branch_id' => $branch->id,
        'customer_id' => null,
        'lines' => [
            ['product_id' => $product->id, 'qty' => 1],
        ],
        'discount' => 0,
        'insurance_share' => 0,
        'payments' => [
            ['method' => 'cash', 'amount' => 79350, 'meta' => ['tendered' => 80000]],
        ],
    ];

    // 69000 + 15% = 79350
    $first = $this->postJson('/api/v1/subscriber/sales', $payload)
        ->assertCreated()
        ->assertJsonPath('data.invoice.total', 79350)
        ->assertJsonPath('data.invoice.payment_status', 'paid')
        ->assertJsonPath('data.invoice.number', 'INV-B1-000001');

    $invoiceId = $first->json('data.invoice.id');

    expect((int) Stock::query()->where('product_id', $product->id)->where('branch_id', $branch->id)->value('qty'))->toBe(8)
        ->and(StockMovement::query()->where('type', StockMovementType::Sale->value)->where('product_id', $product->id)->count())->toBe(1);

    $second = $this->postJson('/api/v1/subscriber/sales', $payload)
        ->assertCreated()
        ->assertJsonPath('data.invoice.id', $invoiceId);

    expect(Invoice::query()->count())->toBe(1)
        ->and((int) Stock::query()->where('product_id', $product->id)->where('branch_id', $branch->id)->value('qty'))->toBe(8);
});

it('rejects discounts above 10 percent', function () {
    ['branch' => $branch, 'product' => $product] = posContext();

    $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'discount' => 10000,
        'payments' => [['method' => 'cash', 'amount' => 1]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['discount']);
});

it('creates a lab order from a pos sale with lenses and partial deposit', function () {
    ['user' => $user, 'branch' => $branch, 'frameId' => $frameId] = posContext();

    $lensId = (int) $user->subscriber->categories()->where('slug', 'lens')->value('id');
    $lab = Lab::factory()->forSubscriber($user->subscriber)->create([
        'name' => 'معمل إيسيلور',
    ]);
    $customer = Customer::factory()->forSubscriber($user->subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    $lens = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $lensId,
        'name' => 'أحادية 1.67',
        'brand_name' => 'Zeiss',
        'sku' => 'LN-SV167',
        'price' => 120000,
        'cost' => 60000,
        'track_stock' => false,
        'made_to_order' => true,
    ])->assertCreated()->json('data.product');

    $frame = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'تيتانيوم',
        'brand_name' => 'Lindberg',
        'sku' => 'FR-LB9612',
        'price' => 80000,
        'cost' => 40000,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 3],
        ],
    ])->assertCreated()->json('data.product');

    // subtotal 200000, vat 30000, total 230000, deposit 50% = 115000
    $response = $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'lines' => [
            ['product_id' => $frame['id'], 'qty' => 1],
            ['product_id' => $lens['id'], 'qty' => 1],
        ],
        'discount' => 0,
        'insurance_share' => 0,
        'order' => [
            'lab_id' => $lab->id,
            'due_at' => now()->addDays(3)->toDateString(),
            'deposit_pct' => 50,
            'lab_note' => 'بدون تلوين',
        ],
        'payments' => [
            ['method' => 'mada', 'amount' => 115000, 'reference' => '418273'],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.total', 230000)
        ->assertJsonPath('data.invoice.payment_status', 'partial')
        ->assertJsonPath('data.invoice.order.stage', 'new')
        ->assertJsonPath('data.invoice.order.lab.name', 'معمل إيسيلور')
        ->assertJsonPath('data.invoice.order.balance_due', 115000);

    $orderId = $response->json('data.invoice.order.id');

    expect(Order::query()->whereKey($orderId)->exists())->toBeTrue()
        ->and(OrderItem::query()->where('order_id', $orderId)->count())->toBe(2)
        ->and($response->json('data.invoice.order.number'))->toStartWith('J-');
});

it('requires a lab order when the cart includes medical lenses', function () {
    ['user' => $user, 'branch' => $branch] = posContext();
    $lensId = (int) $user->subscriber->categories()->where('slug', 'lens')->value('id');
    $customer = Customer::factory()->forSubscriber($user->subscriber)->create();

    $lens = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $lensId,
        'name' => 'عدسة طبية',
        'brand_name' => 'Essilor',
        'sku' => 'LN-TEST1',
        'price' => 50000,
        'track_stock' => false,
        'made_to_order' => true,
    ])->assertCreated()->json('data.product');

    $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'lines' => [['product_id' => $lens['id'], 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 57500]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order']);
});

it('manages sale holds for the cashier', function () {
    ['user' => $user, 'branch' => $branch, 'product' => $product] = posContext();

    $create = $this->postJson('/api/v1/subscriber/sales/holds', [
        'branch_id' => $branch->id,
        'label' => 'Table 1',
        'payload' => [
            'lines' => [['product_id' => $product->id, 'qty' => 2]],
            'discount' => 0,
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.hold.label', 'Table 1');

    $holdId = $create->json('data.hold.id');

    $this->getJson('/api/v1/subscriber/sales/holds')
        ->assertOk()
        ->assertJsonCount(1, 'data.holds');

    $this->deleteJson('/api/v1/subscriber/sales/holds/'.$holdId)
        ->assertOk();

    expect(SaleHold::query()->count())->toBe(0)
        ->and(SaleHold::withTrashed()->whereKey($holdId)->exists())->toBeTrue();

    $other = User::factory()->forSubscriber($user->subscriber)->create([
        'default_branch_id' => $branch->id,
    ]);
    $foreign = SaleHold::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'cashier_id' => $other->id,
        'payload' => ['lines' => []],
    ]);

    $this->deleteJson('/api/v1/subscriber/sales/holds/'.$foreign->id)->assertNotFound();
});

it('blocks selling more than available stock', function () {
    ['branch' => $branch, 'product' => $product] = posContext();

    $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 20]],
        'payments' => [['method' => 'cash', 'amount' => 1587000]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['qty']);
});
