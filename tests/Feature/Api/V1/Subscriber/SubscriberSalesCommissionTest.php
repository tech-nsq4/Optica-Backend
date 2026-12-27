<?php

use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, cashier: User, seller: User, product: Product}
 */
function commissionContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);

    $cashier = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'خالد الكاشير',
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'commission_rate' => 1,
    ]);
    $seller = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'منى البائعة',
        'all_branches' => false,
        'default_branch_id' => $branch->id,
        'commission_rate' => 2.5,
    ]);
    $seller->branches()->sync([$branch->id]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'price' => 50000,
        'cost' => 20000,
        'track_stock' => false,
        'made_to_order' => false,
        'vat_category' => VatCategory::Standard,
    ]);

    Sanctum::actingAs($cashier, ['subscriber']);

    return compact('subscriber', 'branch', 'otherBranch', 'cashier', 'seller', 'product');
}

/**
 * Sells one product for 500 SAR less a 20 SAR discount: net 480 SAR (48000 halalas), total 552 SAR with VAT.
 *
 * @param  array<string, mixed>  $overrides
 */
function sellForCommission(Branch $branch, Product $product, array $overrides = []): TestResponse
{
    return test()->postJson('/api/v1/subscriber/sales', array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'discount' => 2000,
        'payments' => [['method' => 'cash', 'amount' => 55200]],
    ], $overrides));
}

it('credits the cashier by default with commission on net sales before vat', function () {
    $ctx = commissionContext();

    sellForCommission($ctx['branch'], $ctx['product'])
        ->assertCreated()
        ->assertJsonPath('data.invoice.taxable', 48000)
        ->assertJsonPath('data.invoice.salesperson.id', $ctx['cashier']->id)
        ->assertJsonPath('data.invoice.commission_rate', 1)
        ->assertJsonPath('data.invoice.commission_amount', 480);
});

it('freezes the chosen seller rate on the invoice and deducts returns at the same rate', function () {
    $ctx = commissionContext();

    $invoiceId = sellForCommission($ctx['branch'], $ctx['product'], ['salesperson_id' => $ctx['seller']->id])
        ->assertCreated()
        ->assertJsonPath('data.invoice.salesperson.name', 'منى البائعة')
        ->assertJsonPath('data.invoice.commission_rate', 2.5)
        ->assertJsonPath('data.invoice.commission_amount', 1200)
        ->json('data.invoice.id');

    $ctx['seller']->update(['commission_rate' => 10]);

    expect(Invoice::query()->find($invoiceId)->commission_amount)->toBe(1200);

    $lineId = Invoice::query()->find($invoiceId)->lines()->value('id');

    $this->postJson('/api/v1/subscriber/invoices/'.$invoiceId.'/credit-notes', [
        'lines' => [['invoice_line_id' => $lineId, 'qty' => 1, 'restock' => false]],
        'reason' => 'frame_not_suitable',
        'refund_method' => 'cash',
    ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.type', 'credit')
        ->assertJsonPath('data.invoice.salesperson_id', $ctx['seller']->id)
        ->assertJsonPath('data.invoice.commission_rate', 2.5)
        ->assertJsonPath('data.invoice.commission_amount', 1200);
});

it('rejects a salesperson who is inactive or works in another branch', function () {
    $ctx = commissionContext();

    $outsider = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['otherBranch']->id,
    ]);
    $outsider->branches()->sync([$ctx['otherBranch']->id]);

    sellForCommission($ctx['branch'], $ctx['product'], ['salesperson_id' => $outsider->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['salesperson_id']);

    $ctx['seller']->update(['is_active' => false]);

    sellForCommission($ctx['branch'], $ctx['product'], ['salesperson_id' => $ctx['seller']->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['salesperson_id']);

    expect(Invoice::query()->count())->toBe(0);
});

it('lists only active employees of the branch as pos sellers', function () {
    $ctx = commissionContext();

    $outsider = User::factory()->forSubscriber($ctx['subscriber'])->create(['all_branches' => false, 'default_branch_id' => $ctx['otherBranch']->id]);
    $outsider->branches()->sync([$ctx['otherBranch']->id]);
    User::factory()->forSubscriber($ctx['subscriber'])->create([
        'default_branch_id' => $ctx['branch']->id,
        'is_active' => false,
    ]);

    $response = $this->getJson('/api/v1/subscriber/pos/sellers?branch_id='.$ctx['branch']->id)
        ->assertOk()
        ->assertJsonPath('data.default_salesperson_id', $ctx['cashier']->id);

    expect(collect($response->json('data.sellers'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$ctx['cashier']->id, $ctx['seller']->id])->sort()->values()->all());
});

it('sets the employee commission rate from the team screen', function () {
    $ctx = commissionContext();

    $this->putJson('/api/v1/subscriber/team/'.$ctx['seller']->id, ['commission_rate' => 3.75])
        ->assertOk()
        ->assertJsonPath('data.member.commission_rate', 3.75);

    $this->putJson('/api/v1/subscriber/team/'.$ctx['seller']->id, ['commission_rate' => 120])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['commission_rate']);
});

it('reports net commission per seller and skips invoices from before commissions', function () {
    $ctx = commissionContext();

    sellForCommission($ctx['branch'], $ctx['product'], ['salesperson_id' => $ctx['seller']->id])->assertCreated();
    $returnedId = sellForCommission($ctx['branch'], $ctx['product'], ['salesperson_id' => $ctx['seller']->id])
        ->assertCreated()
        ->json('data.invoice.id');
    sellForCommission($ctx['branch'], $ctx['product'])->assertCreated();

    $this->postJson('/api/v1/subscriber/invoices/'.$returnedId.'/credit-notes', [
        'lines' => [['invoice_line_id' => Invoice::query()->find($returnedId)->lines()->value('id'), 'qty' => 1, 'restock' => false]],
        'reason' => 'frame_not_suitable',
        'refund_method' => 'cash',
    ])->assertCreated();

    Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => InvoiceType::Sale,
        'taxable' => 30000,
        'cashier_id' => $ctx['cashier']->id,
        'issued_at' => now(),
    ]);

    $response = $this->getJson('/api/v1/subscriber/reports/commissions')
        ->assertOk()
        ->assertJsonPath('data.tab', 'commissions')
        ->assertJsonPath('data.commissions.0.salesperson_id', $ctx['seller']->id)
        ->assertJsonPath('data.commissions.0.invoice_count', 2)
        ->assertJsonPath('data.commissions.0.return_count', 1)
        ->assertJsonPath('data.commissions.0.net_sales', 48000)
        ->assertJsonPath('data.commissions.0.sales_commission', 2400)
        ->assertJsonPath('data.commissions.0.returns_commission', 1200)
        ->assertJsonPath('data.commissions.0.commission', 1200)
        ->assertJsonPath('data.commissions.1.salesperson_id', $ctx['cashier']->id)
        ->assertJsonPath('data.commissions.1.commission', 480)
        ->assertJsonPath('data.totals.commission', 1680)
        ->assertJsonPath('data.uncommissioned_sales.invoice_count', 1)
        ->assertJsonPath('data.uncommissioned_sales.sales_net', 30000);

    expect($response->json('data.commissions'))->toHaveCount(2);
});

it('hides the commissions tab from users without the profit permission', function () {
    $ctx = commissionContext();
    app(RoleService::class)->ensureDefaults($ctx['subscriber']);

    $manager = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'role_id' => Role::query()->where('subscriber_id', $ctx['subscriber']->id)->where('key', 'manager')->value('id'),
        'all_branches' => true,
        'default_branch_id' => $ctx['branch']->id,
    ]);
    Sanctum::actingAs($manager, ['subscriber']);

    $this->getJson('/api/v1/subscriber/reports/staff')->assertOk();
    $this->getJson('/api/v1/subscriber/reports/commissions')->assertForbidden();
});
