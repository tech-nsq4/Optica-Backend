<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function importUser(): User
{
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

    Sanctum::actingAs($user, ['subscriber']);

    return $user;
}

it('uploads reviews and confirms a csv product import', function () {
    $user = importUser();

    $csv = implode("\n", [
        'sku,name,category_slug,brand_name,barcode,cost,price,vat_category,min_stock,branch_code,qty',
        'FR-TEST1,Clubmaster,frame,Ray-Ban,8053672789012,38000,69000,S,3,B1,6',
    ]);

    $file = UploadedFile::fake()->createWithContent('products.csv', $csv);

    $upload = $this->post('/api/v1/subscriber/products/import', [
        'file' => $file,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.import.status', 'review')
        ->assertJsonPath('data.import.valid_rows', 1)
        ->assertJsonPath('data.import.error_rows', 0);

    $importId = $upload->json('data.import.id');

    $this->getJson('/api/v1/subscriber/imports/'.$importId)
        ->assertOk()
        ->assertJsonPath('data.import.total_rows', 1);

    $this->postJson('/api/v1/subscriber/imports/'.$importId.'/confirm')
        ->assertOk()
        ->assertJsonPath('data.import.status', 'confirmed')
        ->assertJsonPath('data.import.imported_rows', 1);

    $product = Product::query()
        ->where('subscriber_id', $user->subscriber_id)
        ->where('sku', 'FR-TEST1')
        ->firstOrFail();

    expect($product->name)->toBe('Clubmaster')
        ->and($product->price)->toBe(69000);

    $stock = Stock::query()
        ->where('product_id', $product->id)
        ->firstOrFail();

    expect($stock->qty)->toBe(6);
});

it('keeps error rows in review and blocks confirm', function () {
    importUser();

    $csv = implode("\n", [
        'sku,name,category_slug,brand_name,barcode,cost,price,vat_category,min_stock,branch_code,qty',
        ',Broken,frame,Ray-Ban,,38000,69000,S,3,B1,6',
    ]);

    $file = UploadedFile::fake()->createWithContent('bad.csv', $csv);

    $upload = $this->post('/api/v1/subscriber/products/import', [
        'file' => $file,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.import.error_rows', 1);

    $this->postJson('/api/v1/subscriber/imports/'.$upload->json('data.import.id').'/confirm')
        ->assertUnprocessable();
});
