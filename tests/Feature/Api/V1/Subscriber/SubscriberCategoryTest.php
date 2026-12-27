<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function categoryUser(): User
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

it('lists default system categories for a shop', function () {
    $user = categoryUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/categories')
        ->assertOk()
        ->assertJsonCount(count(CategoryService::DEFAULTS), 'data.categories')
        ->assertJsonPath('data.categories.0.slug', 'frame')
        ->assertJsonPath('data.categories.5.slug', 'service')
        ->assertJsonPath('data.categories.0.is_system', true);
});

it('creates a custom category', function () {
    $user = categoryUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/categories', [
        'name' => 'Kids frames',
        'name_ar' => 'إطارات أطفال',
        'requires_brand' => true,
        'track_stock_default' => true,
    ])
        ->assertCreated()
        ->assertJsonPath('data.category.name', 'Kids frames')
        ->assertJsonPath('data.category.slug', 'kids-frames')
        ->assertJsonPath('data.category.is_system', false);
});

it('updates a custom category', function () {
    $user = categoryUser();
    Sanctum::actingAs($user, ['subscriber']);
    app(CategoryService::class)->ensureDefaults($user->subscriber);

    $category = Category::query()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'Custom',
        'slug' => 'custom',
        'requires_brand' => true,
        'track_stock_default' => true,
        'sort' => 20,
        'is_system' => false,
        'is_active' => true,
    ]);

    $this->putJson('/api/v1/subscriber/categories/'.$category->id, [
        'name' => 'Custom updated',
        'name_ar' => 'مخصص',
    ])
        ->assertOk()
        ->assertJsonPath('data.category.name', 'Custom updated');
});

it('blocks deleting system categories', function () {
    $user = categoryUser();
    Sanctum::actingAs($user, ['subscriber']);

    $frameId = $this->getJson('/api/v1/subscriber/categories')
        ->json('data.categories.0.id');

    $this->deleteJson('/api/v1/subscriber/categories/'.$frameId)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category']);
});

it('deletes an unused custom category', function () {
    $user = categoryUser();
    Sanctum::actingAs($user, ['subscriber']);
    app(CategoryService::class)->ensureDefaults($user->subscriber);

    $category = Category::query()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'Temp',
        'slug' => 'temp',
        'requires_brand' => true,
        'track_stock_default' => true,
        'sort' => 30,
        'is_system' => false,
        'is_active' => true,
    ]);

    $this->deleteJson('/api/v1/subscriber/categories/'.$category->id)
        ->assertOk();

    expect(Category::query()->whereKey($category->id)->exists())->toBeFalse();
});

it('hides another shop category', function () {
    $user = categoryUser();
    $other = Subscriber::factory()->active()->create();
    $foreign = Category::factory()->frame()->create(['subscriber_id' => $other->id]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/categories/'.$foreign->id)->assertNotFound();
});
