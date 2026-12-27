<?php

use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, branchTwo: Branch, frameId: int, serviceId: int, accessoryId: int}
 */
function inventoryContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'فرع العليا',
        'building_no' => '7421',
        'street' => 'طريق العليا',
        'district' => 'العليا',
        'city' => 'الرياض',
        'postal_code' => '12241',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);
    $branchTwo = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B2',
        'name' => 'فرع التحلية',
        'building_no' => '3318',
        'street' => 'التحلية',
        'district' => 'الأندلس',
        'city' => 'جدة',
        'postal_code' => '23326',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    $frameId = (int) Category::query()->where('subscriber_id', $subscriber->id)->where('slug', 'frame')->value('id');
    $serviceId = (int) Category::query()->where('subscriber_id', $subscriber->id)->where('slug', 'service')->value('id');
    $accessoryId = (int) Category::query()->where('subscriber_id', $subscriber->id)->where('slug', 'accessory')->value('id');

    return compact('user', 'branch', 'branchTwo', 'frameId', 'serviceId', 'accessoryId');
}

it('creates a frame product with opening stock movements', function () {
    ['user' => $user, 'branch' => $branch, 'branchTwo' => $branchTwo, 'frameId' => $frameId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $response = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'كلوب ماستر',
        'brand_name' => 'Ray-Ban',
        'sku' => 'FR-RB5154',
        'barcode' => '8056597152468',
        'attributes' => [
            'size_a' => 51,
            'bridge' => 21,
            'temple' => 145,
            'color' => 'أسود / ذهبي',
            'material' => 'أسيتيت ومعدن',
            'shape' => 'Browline',
            'gender' => 'men',
        ],
        'cost' => 38000,
        'price' => 69000,
        'vat_category' => 'S',
        'min_stock' => 3,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 9],
            ['branch_id' => $branchTwo->id, 'qty' => 5],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.product.name', 'كلوب ماستر')
        ->assertJsonPath('data.product.sku', 'FR-RB5154')
        ->assertJsonPath('data.product.category.slug', 'frame')
        ->assertJsonPath('data.product.brand.name', 'Ray-Ban')
        ->assertJsonPath('data.product.price', 69000)
        ->assertJsonPath('data.product.total_qty', 14)
        ->assertJsonPath('data.product.category_locked', true);

    expect(Brand::query()->where('subscriber_id', $user->subscriber_id)->where('name', 'Ray-Ban')->exists())->toBeTrue();
    expect(Stock::query()->where('product_id', $response->json('data.product.id'))->sum('qty'))->toBe(14);
    expect(StockMovement::query()->where('type', StockMovementType::Opening->value)->count())->toBe(2);
});

it('creates a service product without brand or stock', function () {
    ['user' => $user, 'serviceId' => $serviceId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $serviceId,
        'name' => 'فحص نظر',
        'sku' => 'SV-EXAM',
        'price' => 15000,
        'vat_category' => 'S',
    ])
        ->assertCreated()
        ->assertJsonPath('data.product.category.slug', 'service')
        ->assertJsonPath('data.product.brand_id', null)
        ->assertJsonPath('data.product.track_stock', false)
        ->assertJsonPath('data.product.total_qty', null);

    expect(Stock::query()->count())->toBe(0);
});

it('lists inventory with branch columns and filters', function () {
    ['user' => $user, 'branch' => $branch, 'frameId' => $frameId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'كلوب ماستر',
        'brand_name' => 'Ray-Ban',
        'sku' => 'FR-RB5154',
        'price' => 69000,
        'cost' => 38000,
        'min_stock' => 3,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 2],
        ],
    ])->assertCreated();

    $response = $this->getJson('/api/v1/subscriber/inventory?q=كلوب&low=1&category='.$frameId)
        ->assertOk()
        ->assertJsonPath('data.summary.active_products', 1)
        ->assertJsonPath('data.summary.low_stock_products', 1)
        ->assertJsonCount(1, 'data.products')
        ->assertJsonPath('data.products.0.sku', 'FR-RB5154')
        ->assertJsonPath('data.products.0.total_qty', 2);

    expect($response->json('data.products.0.stock_by_branch.0.branch_id'))->toBe($branch->id);
    expect($response->json('data.products.0.stock_by_branch.0.qty'))->toBe(2);
});

it('locks category after opening stock movement', function () {
    ['user' => $user, 'branch' => $branch, 'frameId' => $frameId, 'accessoryId' => $accessoryId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $create = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'Frame',
        'brand_name' => 'Oakley',
        'sku' => 'FR-OK1',
        'price' => 50000,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 1],
        ],
    ])->assertCreated();

    $productId = $create->json('data.product.id');

    $this->putJson('/api/v1/subscriber/products/'.$productId, [
        'category_id' => $accessoryId,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category_id']);
});

it('updates product price without changing historical stock qty', function () {
    ['user' => $user, 'branch' => $branch, 'accessoryId' => $accessoryId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $create = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $accessoryId,
        'name' => 'بخاخ تنظيف',
        'brand_name' => 'House',
        'sku' => 'AC-CLN',
        'price' => 2500,
        'cost' => 600,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 10],
        ],
    ])->assertCreated();

    $productId = $create->json('data.product.id');

    $this->putJson('/api/v1/subscriber/products/'.$productId, [
        'price' => 3000,
        'name' => 'بخاخ تنظيف العدسات',
    ])
        ->assertOk()
        ->assertJsonPath('data.product.price', 3000)
        ->assertJsonPath('data.product.name', 'بخاخ تنظيف العدسات');

    expect(Stock::query()->where('product_id', $productId)->value('qty'))->toBe(10);
});

it('adds stock to an existing product via receipt movement', function () {
    ['user' => $user, 'branch' => $branch, 'frameId' => $frameId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $create = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'كلوب ماستر',
        'brand_name' => 'Ray-Ban',
        'sku' => 'FR-RB5154',
        'price' => 69000,
        'cost' => 38000,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 9],
        ],
    ])->assertCreated();

    $productId = $create->json('data.product.id');

    $this->postJson('/api/v1/subscriber/products/'.$productId.'/stock', [
        'branch_id' => $branch->id,
        'qty' => 6,
        'unit_cost' => 40000,
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Stock added successfully.')
        ->assertJsonPath('data.product.total_qty', 15)
        ->assertJsonPath('data.product.stock_by_branch.0.qty', 15);

    expect(StockMovement::query()->where('product_id', $productId)->where('type', StockMovementType::Receipt->value)->count())->toBe(1)
        ->and((int) Stock::query()->where('product_id', $productId)->where('branch_id', $branch->id)->value('qty'))->toBe(15);
});

it('rejects adding stock to a non-tracked product', function () {
    ['user' => $user, 'branch' => $branch, 'serviceId' => $serviceId] = inventoryContext();
    Sanctum::actingAs($user, ['subscriber']);

    $create = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $serviceId,
        'name' => 'فحص نظر',
        'sku' => 'SV-EXAM',
        'price' => 15000,
    ])->assertCreated();

    $this->postJson('/api/v1/subscriber/products/'.$create->json('data.product.id').'/stock', [
        'branch_id' => $branch->id,
        'qty' => 1,
        'unit_cost' => 1000,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['product']);
});

it('rejects access to another shop product', function () {
    ['user' => $user] = inventoryContext();
    $other = Subscriber::factory()->active()->create();
    $brand = Brand::factory()->create(['subscriber_id' => $other->id, 'name' => 'Other']);
    $category = Category::factory()->frame()->create(['subscriber_id' => $other->id]);
    $product = Product::factory()->create([
        'subscriber_id' => $other->id,
        'brand_id' => $brand->id,
        'category_id' => $category->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/products/'.$product->id)->assertNotFound();
});

it('lists brands for the product form select', function () {
    ['user' => $user] = inventoryContext();
    Brand::factory()->create(['subscriber_id' => $user->subscriber_id, 'name' => 'Ray-Ban']);
    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/brands')
        ->assertOk()
        ->assertJsonPath('data.brands.0.name', 'Ray-Ban');
});
