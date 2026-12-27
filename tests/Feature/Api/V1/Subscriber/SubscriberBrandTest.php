<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function brandUser(): User
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'Main',
        'building_no' => '1234',
        'street' => 'Street',
        'district' => 'District',
        'city' => 'Riyadh',
        'postal_code' => '12345',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    return User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
}

it('lists brands for the shop', function () {
    $user = brandUser();
    Brand::factory()->create(['subscriber_id' => $user->subscriber_id, 'name' => 'Ray-Ban', 'is_active' => true]);
    Brand::factory()->create(['subscriber_id' => $user->subscriber_id, 'name' => 'Hidden', 'is_active' => false]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/brands')
        ->assertOk()
        ->assertJsonCount(2, 'data.brands');

    $this->getJson('/api/v1/subscriber/brands?active_only=true')
        ->assertOk()
        ->assertJsonCount(1, 'data.brands')
        ->assertJsonPath('data.brands.0.name', 'Ray-Ban');
});

it('creates a brand', function () {
    $user = brandUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/brands', [
        'name' => 'Oakley',
    ])
        ->assertCreated()
        ->assertJsonPath('data.brand.name', 'Oakley')
        ->assertJsonPath('data.brand.is_active', true);

    $this->assertDatabaseHas('brands', [
        'subscriber_id' => $user->subscriber_id,
        'name' => 'Oakley',
    ]);
});

it('rejects duplicate brand names in the same shop', function () {
    $user = brandUser();
    Brand::factory()->create(['subscriber_id' => $user->subscriber_id, 'name' => 'Ray-Ban']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/brands', ['name' => 'Ray-Ban'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('shows updates and soft-deletes a brand', function () {
    $user = brandUser();
    $brand = Brand::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'Tom Ford',
        'is_active' => true,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/brands/'.$brand->id)
        ->assertOk()
        ->assertJsonPath('data.brand.name', 'Tom Ford');

    $this->putJson('/api/v1/subscriber/brands/'.$brand->id, [
        'name' => 'Tom Ford Updated',
        'is_active' => false,
    ])
        ->assertOk()
        ->assertJsonPath('data.brand.name', 'Tom Ford Updated')
        ->assertJsonPath('data.brand.is_active', false);

    $this->deleteJson('/api/v1/subscriber/brands/'.$brand->id)
        ->assertOk()
        ->assertJsonPath('message', 'Brand deleted successfully.');

    $this->assertSoftDeleted('brands', ['id' => $brand->id]);
});

it('blocks deleting a brand that has products', function () {
    $user = brandUser();
    $brand = Brand::factory()->create(['subscriber_id' => $user->subscriber_id, 'name' => 'Zeiss']);
    $category = Category::factory()->frame()->create(['subscriber_id' => $user->subscriber_id]);
    Product::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'brand_id' => $brand->id,
        'category_id' => $category->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->deleteJson('/api/v1/subscriber/brands/'.$brand->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['brand']);
});

it('hides another shop brand', function () {
    $user = brandUser();
    $other = Subscriber::factory()->active()->create();
    $foreign = Brand::factory()->create(['subscriber_id' => $other->id, 'name' => 'Foreign']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/brands/'.$foreign->id)->assertNotFound();
});
