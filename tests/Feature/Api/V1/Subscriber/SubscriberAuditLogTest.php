<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\AuditLog;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('writes an audit log when a sale is created', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    $category = Category::query()->firstOrCreate(
        ['subscriber_id' => $subscriber->id, 'slug' => 'service'],
        ['name' => 'Service', 'name_ar' => 'خدمة', 'requires_brand' => false, 'track_stock_default' => false],
    );

    $product = Product::factory()->create([
        'subscriber_id' => $subscriber->id,
        'category_id' => $category->id,
        'price' => 10000,
        'track_stock' => false,
        'is_active' => true,
        'vat_category' => VatCategory::Zero,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'discount' => 0,
        'payments' => [['method' => 'cash', 'amount' => 10000]],
    ])->assertCreated();

    $log = AuditLog::query()->where('action', 'sale.created')->first();

    expect($log)->not->toBeNull()
        ->and($log->subscriber_id)->toBe($subscriber->id)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->after['total'] ?? null)->toBe(10000);
});
