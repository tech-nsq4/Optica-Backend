<?php

use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, product: Product, supplier: Supplier}
 */
function receiptContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);

    $category = Category::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('slug', 'frame')
        ->firstOrFail();

    $product = Product::factory()->create([
        'subscriber_id' => $subscriber->id,
        'category_id' => $category->id,
        'name' => 'Ray-Ban كلوب ماستر',
        'cost' => 38000,
        'track_stock' => true,
    ]);

    $supplier = Supplier::factory()->create([
        'subscriber_id' => $subscriber->id,
        'name' => 'Luxottica',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'product', 'supplier');
}

it('lists and creates suppliers', function () {
    $ctx = receiptContext();

    $this->getJson('/api/v1/subscriber/suppliers')
        ->assertOk()
        ->assertJsonPath('data.suppliers.0.name', 'Luxottica');

    $this->postJson('/api/v1/subscriber/suppliers', [
        'name' => 'Zeiss Vision Care',
        'phone' => '0112345678',
    ])
        ->assertCreated()
        ->assertJsonPath('data.supplier.name', 'Zeiss Vision Care');
});

it('receives stock from a supplier and updates weighted average cost', function () {
    $ctx = receiptContext();

    Stock::query()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'product_id' => $ctx['product']->id,
        'qty' => 4,
        'avg_cost' => 40000,
    ]);

    $response = $this->postJson('/api/v1/subscriber/stock/receipts', [
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'SI-100',
        'items' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 6,
                'unit_cost' => 38000,
            ],
        ],
    ])->assertCreated();

    $response
        ->assertJsonPath('data.receipt.pieces_count', 6)
        ->assertJsonPath('data.receipt.total_cost', 228000)
        ->assertJsonPath('data.receipt.supplier.name', 'Luxottica');

    $stock = Stock::query()
        ->where('branch_id', $ctx['branch']->id)
        ->where('product_id', $ctx['product']->id)
        ->firstOrFail();

    expect($stock->qty)->toBe(10)
        ->and($stock->avg_cost)->toBe(38800);

    expect(StockMovement::query()
        ->where('product_id', $ctx['product']->id)
        ->where('type', StockMovementType::Receipt->value)
        ->count())->toBe(1);

    $id = $response->json('data.receipt.id');
    $this->getJson('/api/v1/subscriber/stock/receipts/'.$id)
        ->assertOk()
        ->assertJsonPath('data.receipt.number', 'RC-0001');
});
