<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated product listing', function () {
    $this->getJson('/api/v1/subscriber/products')->assertUnauthorized();
});

it('lists the shop products for purchase forms', function () {
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $categoryId = (int) Category::query()->where('subscriber_id', $subscriber->id)->where('slug', 'frame')->value('id');

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => $categoryId,
        'name' => 'إطار الدورة',
        'sku' => 'FR90566',
        'price' => 20000,
        'cost' => 8000,
    ]);
    Product::factory()->create([
        'name' => 'Other Shop Frame',
        'sku' => 'FR-OTHER',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/products')
        ->assertOk()
        ->assertJsonCount(1, 'data.products')
        ->assertJsonPath('data.products.0.id', $product->id)
        ->assertJsonPath('data.products.0.sku', 'FR90566');
});
