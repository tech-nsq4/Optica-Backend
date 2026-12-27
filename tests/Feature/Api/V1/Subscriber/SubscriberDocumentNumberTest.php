<?php

use App\Enums\Subscriber\SequenceType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Sequence;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, first: Branch, second: Branch, product: Product, supplier: Supplier}
 */
function documentNumberContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $first = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $second = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $first->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'cost' => 20000,
        'track_stock' => true,
    ]);

    foreach ([$first, $second] as $branch) {
        Stock::query()->create([
            'subscriber_id' => $subscriber->id,
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'qty' => 10,
            'avg_cost' => 20000,
        ]);
    }

    $supplier = Supplier::factory()->create(['subscriber_id' => $subscriber->id]);

    Sanctum::actingAs($owner, ['subscriber']);

    return compact('subscriber', 'first', 'second', 'product', 'supplier');
}

function documentNumberPurchase(Branch $branch, Product $product, Supplier $supplier): string
{
    return test()->postJson('/api/v1/subscriber/purchases', [
        'status' => 'draft',
        'supplier_id' => $supplier->id,
        'branch_id' => $branch->id,
        'invoice_date' => now()->toDateString(),
        'lines' => [['product_id' => $product->id, 'qty' => 1, 'unit_cost' => 10000]],
    ])->assertCreated()->json('data.purchase.number');
}

it('numbers purchases and transfers across branches without collisions', function () {
    $ctx = documentNumberContext();

    expect(documentNumberPurchase($ctx['first'], $ctx['product'], $ctx['supplier']))->toBe('PO-0001')
        ->and(documentNumberPurchase($ctx['second'], $ctx['product'], $ctx['supplier']))->toBe('PO-0002')
        ->and(documentNumberPurchase($ctx['first'], $ctx['product'], $ctx['supplier']))->toBe('PO-0003');

    $transfer = fn (Branch $from, Branch $to): string => $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $from->id,
        'to_branch_id' => $to->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
    ])->assertCreated()->json('data.transfer.number');

    expect($transfer($ctx['first'], $ctx['second']))->toBe('TR-0001')
        ->and($transfer($ctx['second'], $ctx['first']))->toBe('TR-0002');
});

it('skips numbers already taken by the old per-branch counters', function () {
    $ctx = documentNumberContext();

    PurchaseInvoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['second']->id,
        'supplier_id' => $ctx['supplier']->id,
        'number' => 'PO-0001',
    ]);
    PurchaseInvoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['second']->id,
        'supplier_id' => $ctx['supplier']->id,
        'number' => 'PO-0002',
    ]);
    Sequence::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['second']->id,
        'type' => SequenceType::Purchase,
        'next_value' => 3,
    ]);

    expect(documentNumberPurchase($ctx['second'], $ctx['product'], $ctx['supplier']))->toBe('PO-0003')
        ->and(documentNumberPurchase($ctx['first'], $ctx['product'], $ctx['supplier']))->toBe('PO-0004');
});
