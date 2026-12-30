<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('keeps issued_at unchanged when a sale invoice is updated', function () {
    $subscriber = Subscriber::factory()->active()->create([
        'vat_number' => '300000000000003',
    ]);
    app(CategoryService::class)->ensureDefaults($subscriber);
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'sku' => 'FR-ISSUE-1',
        'price' => 20000,
        'cost' => 8000,
        'track_stock' => true,
    ]);
    Stock::query()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'qty' => 3,
        'avg_cost' => 8000,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $created = $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 23000]],
    ])->assertCreated();

    $invoiceId = (int) $created->json('data.invoice.id');
    $issuedAt = (string) DB::table('invoices')->where('id', $invoiceId)->value('issued_at');

    Invoice::query()->whereKey($invoiceId)->update([
        'zatca_status' => 'reported',
    ]);

    expect((string) DB::table('invoices')->where('id', $invoiceId)->value('issued_at'))->toBe($issuedAt);

    $this->getJson('/api/v1/subscriber/dashboard')
        ->assertOk()
        ->assertJsonPath('data.kpis.sales_today.amount', 23000);
});
