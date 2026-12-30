<?php

use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\TransferStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Transfer;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{
 *     user: User,
 *     from: Branch,
 *     to: Branch,
 *     product: Product
 * }
 */
function transferContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $from = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $to = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B2',
        'name' => 'التحلية',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $from->id,
        'name' => 'منيرة القحطاني',
    ]);

    $frameId = (int) $subscriber->categories()->where('slug', 'frame')->value('id');
    $brand = Brand::factory()->create(['subscriber_id' => $subscriber->id, 'name' => 'Ray-Ban']);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => $frameId,
        'brand_id' => $brand->id,
        'name' => 'كلوب ماستر',
        'sku' => 'FR-RB5154',
        'track_stock' => true,
        'cost' => 38000,
        'price' => 69000,
    ]);

    Stock::query()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $from->id,
        'product_id' => $product->id,
        'qty' => 9,
        'avg_cost' => 38000,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'from', 'to', 'product');
}

it('creates a transfer and deducts source stock', function () {
    $ctx = transferContext();

    $response = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'note' => 'لطلب عميل',
        'items' => [
            ['product_id' => $ctx['product']->id, 'qty' => 3],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.transfer.number', 'TR-0001')
        ->assertJsonPath('data.transfer.status', 'in_transit')
        ->assertJsonPath('data.transfer.pieces_count', 3)
        ->assertJsonPath('data.transfer.from_branch.code', 'B1')
        ->assertJsonPath('data.transfer.to_branch.code', 'B2');

    expect((int) Stock::query()->where('branch_id', $ctx['from']->id)->where('product_id', $ctx['product']->id)->value('qty'))->toBe(6)
        ->and(StockMovement::query()->where('type', StockMovementType::TransferOut->value)->count())->toBe(1)
        ->and((int) Stock::query()->where('branch_id', $ctx['to']->id)->where('product_id', $ctx['product']->id)->value('qty') ?? 0)->toBe(0);

    $this->getJson('/api/v1/subscriber/transfers?box=outgoing')
        ->assertOk()
        ->assertJsonPath('data.counts.outgoing', 1)
        ->assertJsonPath('data.transfers.0.id', $response->json('data.transfer.id'));
});

it('receives a transfer fully and marks received', function () {
    $ctx = transferContext();

    $created = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'items' => [
            ['product_id' => $ctx['product']->id, 'qty' => 2],
        ],
    ])->assertCreated();

    $id = $created->json('data.transfer.id');

    $this->postJson('/api/v1/subscriber/transfers/'.$id.'/receive', [
        'items' => [
            ['product_id' => $ctx['product']->id, 'received_qty' => 2],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.transfer.status', 'received')
        ->assertJsonPath('data.transfer.received_pieces_count', 2);

    expect((int) Stock::query()->where('branch_id', $ctx['to']->id)->where('product_id', $ctx['product']->id)->value('qty'))->toBe(2)
        ->and(StockMovement::query()->where('type', StockMovementType::TransferIn->value)->count())->toBe(1);
});

it('marks discrepancy when short and restores stock on cancel', function () {
    $ctx = transferContext();

    $id = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'items' => [
            ['product_id' => $ctx['product']->id, 'qty' => 5],
        ],
    ])->assertCreated()->json('data.transfer.id');

    $this->postJson('/api/v1/subscriber/transfers/'.$id.'/receive', [
        'items' => [
            ['product_id' => $ctx['product']->id, 'received_qty' => 4],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.transfer.status', 'discrepancy')
        ->assertJsonPath('data.transfer.received_pieces_count', 4);

    expect((int) Stock::query()->where('branch_id', $ctx['to']->id)->where('product_id', $ctx['product']->id)->value('qty'))->toBe(4);

    $id2 = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'items' => [
            ['product_id' => $ctx['product']->id, 'qty' => 2],
        ],
    ])->assertCreated()->json('data.transfer.id');

    expect((int) Stock::query()->where('branch_id', $ctx['from']->id)->where('product_id', $ctx['product']->id)->value('qty'))->toBe(2);

    $this->postJson('/api/v1/subscriber/transfers/'.$id2.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.transfer.status', 'cancelled');

    expect((int) Stock::query()->where('branch_id', $ctx['from']->id)->where('product_id', $ctx['product']->id)->value('qty'))->toBe(4)
        ->and(Transfer::query()->find($id2)?->status)->toBe(TransferStatus::Cancelled);
});

it('rejects receiving more than sent and insufficient source stock', function () {
    $ctx = transferContext();

    $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'items' => [
            ['product_id' => $ctx['product']->id, 'qty' => 20],
        ],
    ])->assertUnprocessable();

    $id = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'items' => [
            ['product_id' => $ctx['product']->id, 'qty' => 3],
        ],
    ])->assertCreated()->json('data.transfer.id');

    $this->postJson('/api/v1/subscriber/transfers/'.$id.'/receive', [
        'items' => [
            ['product_id' => $ctx['product']->id, 'received_qty' => 4],
        ],
    ])->assertUnprocessable();
});

it('reads incoming and outgoing relative to the requested branch', function () {
    $ctx = transferContext();
    $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $ctx['to']->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
    ])->assertCreated();

    $this->getJson('/api/v1/subscriber/transfers?box=incoming&branch_id='.$ctx['to']->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.transfers')
        ->assertJsonPath('data.counts', ['all' => 1, 'incoming' => 1, 'outgoing' => 0]);

    $this->getJson('/api/v1/subscriber/transfers?box=incoming&branch_id='.$ctx['from']->id)
        ->assertOk()
        ->assertJsonCount(0, 'data.transfers')
        ->assertJsonPath('data.counts', ['all' => 1, 'incoming' => 0, 'outgoing' => 1]);
});

it('lists only the active branches of the shop as destinations and rejects inactive ones', function () {
    $ctx = transferContext();
    $inactive = Branch::factory()->create(['subscriber_id' => $ctx['user']->subscriber_id, 'code' => 'B3', 'is_active' => false]);
    Branch::factory()->create();

    $ids = $this->getJson('/api/v1/subscriber/transfers/branches')->assertOk()->json('data.branches.*.id');
    expect($ids)->toBe([$ctx['from']->id, $ctx['to']->id]);

    $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['from']->id,
        'to_branch_id' => $inactive->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('to_branch_id');
});
