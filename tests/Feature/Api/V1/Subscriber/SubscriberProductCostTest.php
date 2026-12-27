<?php

use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\JournalService;
use App\Services\Subscriber\RoleService;
use App\Services\Subscriber\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, product: Product}
 */
function productCostContext(): array
{
    $subscriber = Subscriber::factory()->active()->withAutoJournal()->create();
    app(RoleService::class)->ensureDefaults($subscriber);
    app(JournalService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create(['sku' => 'OLD-1', 'cost' => null]);
    app(StockService::class)->move($product, $branch->id, 5, StockMovementType::Opening, $owner->id);
    app(StockService::class)->move($product, $otherBranch->id, 3, StockMovementType::Opening, $owner->id);

    Sanctum::actingAs($owner, ['subscriber']);

    return compact('subscriber', 'branch', 'otherBranch', 'owner', 'product');
}

/**
 * @return array<string, int>
 */
function productCostNetByCode(int $assignmentId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query->where('source_type', 'cost_assignment')->where('source_id', $assignmentId))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return $totals;
}

it('values old stock without cost against capital, blocks new stock until then and cancels cleanly', function () {
    $ctx = productCostContext();
    $productUrl = '/api/v1/subscriber/products/'.$ctx['product']->id;

    $this->getJson('/api/v1/subscriber/products/unknown-cost')
        ->assertOk()
        ->assertJsonPath('data.total_qty', 8)
        ->assertJsonPath('data.products.0.sku', 'OLD-1')
        ->assertJsonPath('data.products.0.catalog_cost', null)
        ->assertJsonPath('data.products.0.branches.0.branch_id', $ctx['branch']->id)
        ->assertJsonPath('data.products.0.branches.0.qty', 5)
        ->assertJsonPath('data.products.0.branches.1.qty', 3);

    $this->postJson($productUrl.'/stock', ['branch_id' => $ctx['branch']->id, 'qty' => 2, 'unit_cost' => 6000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['unit_cost' => 'Set the cost of the old stock of OLD-1 first.']);

    $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['branch']->id,
        'to_branch_id' => $ctx['otherBranch']->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.product_id' => 'Set the cost of the old stock of OLD-1 first.']);

    $first = $this->postJson($productUrl.'/cost-assignments', ['unit_cost' => 5000, 'notes' => 'من فاتورة 2024'])
        ->assertCreated()
        ->assertJsonPath('data.assignment.unit_cost', 5000)
        ->assertJsonPath('data.assignment.previous_cost', null)
        ->assertJsonPath('data.assignment.qty', 8)
        ->assertJsonPath('data.assignment.value', 40000)
        ->assertJsonPath('data.assignment.branches.0', ['branch_id' => $ctx['branch']->id, 'qty' => 5, 'value' => 25000])
        ->assertJsonPath('data.assignment.branches.1', ['branch_id' => $ctx['otherBranch']->id, 'qty' => 3, 'value' => 15000])
        ->json('data.assignment.id');

    expect($ctx['product']->fresh()->cost)->toBe(5000)
        ->and(Stock::query()->where('product_id', $ctx['product']->id)->pluck('avg_cost')->all())->toBe([5000, 5000])
        ->and(productCostNetByCode($first))->toBe(['1160' => 40000, '3100' => -40000]);

    $this->getJson('/api/v1/subscriber/products/unknown-cost')
        ->assertOk()
        ->assertJsonPath('data.products', [])
        ->assertJsonPath('data.total_qty', 0);

    $this->postJson($productUrl.'/cost-assignments', ['unit_cost' => 5000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['product' => 'This product has no stock without a cost.']);

    $this->postJson('/api/v1/subscriber/products/cost-assignments/'.$first.'/cancel', ['reason' => 'السعر غلط'])
        ->assertOk()
        ->assertJsonPath('data.assignment.cancel_reason', 'السعر غلط');

    expect($ctx['product']->fresh()->cost)->toBeNull()
        ->and(Stock::query()->where('product_id', $ctx['product']->id)->pluck('avg_cost')->all())->toBe([0, 0])
        ->and(array_filter(productCostNetByCode($first)))->toBe([]);

    $this->postJson('/api/v1/subscriber/products/cost-assignments/'.$first.'/cancel')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['assignment' => 'This cost assignment is already cancelled.']);

    $second = $this->postJson($productUrl.'/cost-assignments', ['unit_cost' => 4500])
        ->assertCreated()
        ->json('data.assignment.id');

    $this->postJson($productUrl.'/stock', ['branch_id' => $ctx['branch']->id, 'qty' => 2, 'unit_cost' => 6000])
        ->assertSuccessful();

    expect(Stock::query()->where('product_id', $ctx['product']->id)->where('branch_id', $ctx['branch']->id)->value('avg_cost'))->toBe(4929);

    $this->postJson('/api/v1/subscriber/products/cost-assignments/'.$second.'/cancel')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['assignment' => 'The stock of this product moved after the cost was set, so it cannot be cancelled.']);

    $this->getJson('/api/v1/subscriber/products/cost-assignments?product_id='.$ctx['product']->id)
        ->assertOk()
        ->assertJsonCount(2, 'data.assignments')
        ->assertJsonPath('data.assignments.0.id', $second)
        ->assertJsonPath('data.assignments.0.cancelled_at', null)
        ->assertJsonPath('data.assignments.1.product.sku', 'OLD-1');
});

it('restricts cost assignment to cost viewers with access to all branches', function () {
    $ctx = productCostContext();
    $url = '/api/v1/subscriber/products/'.$ctx['product']->id.'/cost-assignments';

    $storekeeper = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'storekeeper',
        'name' => 'أمين مخزن',
        'is_system' => false,
        'permissions' => ['inventory.view', 'inventory.manage'],
    ]);
    Sanctum::actingAs(User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => true,
        'role_id' => $storekeeper->id,
    ]), ['subscriber']);

    $this->postJson($url, ['unit_cost' => 5000])->assertForbidden();

    $storekeeper->forceFill(['permissions' => ['inventory.view', 'inventory.manage', 'inventory.view_cost']])->save();
    $branchUser = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
        'role_id' => $storekeeper->id,
    ]);
    $branchUser->branches()->sync([$ctx['branch']->id]);
    Sanctum::actingAs($branchUser, ['subscriber']);

    $this->postJson($url, ['unit_cost' => 5000])->assertForbidden();
    $this->getJson('/api/v1/subscriber/products/unknown-cost')->assertForbidden();

    Sanctum::actingAs($ctx['owner'], ['subscriber']);
    $this->postJson($url, ['unit_cost' => 0])->assertUnprocessable()->assertJsonValidationErrors(['unit_cost']);

    $foreign = Product::factory()->create();
    $this->postJson('/api/v1/subscriber/products/'.$foreign->id.'/cost-assignments', ['unit_cost' => 5000])->assertNotFound();
});
