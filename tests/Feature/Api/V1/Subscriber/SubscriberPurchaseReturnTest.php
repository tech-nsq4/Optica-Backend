<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->travelTo(Carbon::parse('2026-06-15 09:00:00', 'Asia/Riyadh'));
});

/**
 * Ten frames on hand at 200 SAR, then a posted purchase of five more at 260 SAR + 15% VAT, paid in full.
 *
 * @return array{subscriber: Subscriber, branch: Branch, owner: User, product: Product, supplier: Supplier, purchase: PurchaseInvoice}
 */
function purchaseReturnContext(): array
{
    $subscriber = Subscriber::factory()->active()->withAutoJournal()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'sku' => 'FR-PR-1',
        'price' => 50000,
        'cost' => 20000,
        'track_stock' => true,
        'made_to_order' => false,
        'vat_category' => VatCategory::Standard,
    ]);

    Stock::query()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'qty' => 10,
        'avg_cost' => 20000,
    ]);

    $supplier = Supplier::factory()->create(['subscriber_id' => $subscriber->id, 'name' => 'Luxottica']);

    Sanctum::actingAs($owner, ['subscriber']);

    $purchaseId = test()->postJson('/api/v1/subscriber/purchases', [
        'status' => 'posted',
        'supplier_id' => $supplier->id,
        'branch_id' => $branch->id,
        'supplier_invoice_no' => 'LX-900',
        'invoice_date' => '2026-06-10',
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [['product_id' => $product->id, 'qty' => 5, 'unit_cost' => 26000]],
        'payment' => ['amount' => 149500, 'method' => 'cash'],
    ])->assertCreated()->json('data.purchase.id');

    $purchase = PurchaseInvoice::query()->findOrFail($purchaseId);

    return compact('subscriber', 'branch', 'owner', 'product', 'supplier', 'purchase');
}

/**
 * @return array<string, int>
 */
function purchaseReturnPostedByCode(int $returnId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query->where('source_type', 'purchase_return')->where('source_id', $returnId))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return array_filter($totals, fn (int $net): bool => $net !== 0);
}

it('returns goods to the supplier at average cost, books the price gap and closes the invoice exactly', function () {
    $ctx = purchaseReturnContext();
    $lineId = (int) $ctx['purchase']->lines()->value('id');

    $stock = fn (): Stock => Stock::query()->where('branch_id', $ctx['branch']->id)->where('product_id', $ctx['product']->id)->firstOrFail();
    expect($stock()->qty)->toBe(15)->and($stock()->avg_cost)->toBe(22000);

    $first = $this->postJson('/api/v1/subscriber/purchases/'.$ctx['purchase']->id.'/returns', [
        'reason' => 'كسر في الشحنة',
        'lines' => [['purchase_line_id' => $lineId, 'qty' => 2]],
        'refund' => ['amount' => 59800, 'method' => 'cash', 'reference' => 'RF-1'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.return.number', 'PR-0001')
        ->assertJsonPath('data.return.return_date', '2026-06-15')
        ->assertJsonPath('data.return.subtotal', 52000)
        ->assertJsonPath('data.return.vat', 7800)
        ->assertJsonPath('data.return.total', 59800)
        ->assertJsonPath('data.return.stock_cost', 44000)
        ->assertJsonPath('data.return.refund_amount', 59800)
        ->assertJsonPath('data.return.lines.0.avg_cost', 22000)
        ->assertJsonPath('data.purchase.returned', 59800)
        ->assertJsonPath('data.purchase.paid', 89700)
        ->assertJsonPath('data.purchase.remaining', 0)
        ->assertJsonPath('data.purchase.supplier_credit', 0)
        ->assertJsonPath('data.purchase.lines.0.returned_qty', 2)
        ->assertJsonPath('data.purchase.lines.0.returnable_qty', 3)
        ->assertJsonPath('data.purchase.returns.0.number', 'PR-0001');

    expect($stock()->qty)->toBe(13)
        ->and($stock()->avg_cost)->toBe(22000)
        ->and(StockMovement::query()->where('type', 'supplier_return')->value('qty'))->toBe(-2)
        ->and(purchaseReturnPostedByCode($first->json('data.return.id')))->toEqual([
            '1110' => 59800,
            '1150202' => -7800,
            '1160' => -44000,
            '5010' => -8000,
        ]);

    $second = $this->postJson('/api/v1/subscriber/purchases/'.$ctx['purchase']->id.'/returns', [
        'lines' => [['purchase_line_id' => $lineId, 'qty' => 3]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.return.number', 'PR-0002')
        ->assertJsonPath('data.return.subtotal', 78000)
        ->assertJsonPath('data.return.vat', 11700)
        ->assertJsonPath('data.purchase.returned', 149500)
        ->assertJsonPath('data.purchase.remaining', 0)
        ->assertJsonPath('data.purchase.supplier_credit', 89700)
        ->assertJsonPath('data.purchase.lines.0.returnable_qty', 0);

    expect(purchaseReturnPostedByCode($second->json('data.return.id')))->toEqual([
        '2110' => 89700,
        '1150202' => -11700,
        '1160' => -66000,
        '5010' => -12000,
    ])->and($stock()->qty)->toBe(10)->and($stock()->avg_cost)->toBe(22000);

    JournalEntry::query()->with('lines')->get()->each(function (JournalEntry $entry): void {
        expect((int) $entry->lines->sum('debit'))->toBe((int) $entry->lines->sum('credit'));
    });

    $this->postJson('/api/v1/subscriber/purchases/'.$ctx['purchase']->id.'/returns', [
        'lines' => [['purchase_line_id' => $lineId, 'qty' => 1]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty' => 'This line was already returned in full.']);

    $this->getJson('/api/v1/subscriber/purchase-returns?supplier_id='.$ctx['supplier']->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.returns.0.number', 'PR-0002');

    $this->getJson('/api/v1/subscriber/purchase-returns/'.$first->json('data.return.id'))
        ->assertOk()
        ->assertJsonPath('data.return.refund_method', 'cash')
        ->assertJsonPath('data.return.purchase.number', $ctx['purchase']->number);

    $this->getJson('/api/v1/subscriber/reports/vat?preset=month')
        ->assertOk()
        ->assertJsonPath('data.totals.input.purchases_vat', 19500)
        ->assertJsonPath('data.totals.input.purchase_returns_vat', 19500)
        ->assertJsonPath('data.totals.input.total', 0);
});

it('guards supplier returns against bad quantities, stock, refunds, locks and other shops', function () {
    $ctx = purchaseReturnContext();
    $purchaseId = $ctx['purchase']->id;
    $lineId = (int) $ctx['purchase']->lines()->value('id');
    $url = '/api/v1/subscriber/purchases/'.$purchaseId.'/returns';

    $this->postJson($url, ['lines' => [['purchase_line_id' => $lineId, 'qty' => 6]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty' => 'Return qty must be between 1 and 5.']);

    $otherPurchase = PurchaseInvoice::factory()->posted()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_id' => $ctx['supplier']->id,
    ]);
    $foreignLineId = (int) $otherPurchase->lines()->create([
        'product_id' => $ctx['product']->id, 'qty' => 1, 'unit_cost' => 100, 'line_total' => 100,
    ])->id;

    $this->postJson($url, ['lines' => [['purchase_line_id' => $foreignLineId, 'qty' => 1]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.purchase_line_id' => 'This line is not on the purchase invoice.']);

    $this->postJson($url, [
        'lines' => [['purchase_line_id' => $lineId, 'qty' => 1]],
        'refund' => ['amount' => 30000, 'method' => 'cash'],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['refund.amount' => 'The supplier can refund at most 29900 halalas on this return.']);

    $this->postJson($url, ['return_date' => '2026-06-09', 'lines' => [['purchase_line_id' => $lineId, 'qty' => 1]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['return_date' => 'The return date cannot be before the purchase invoice date.']);

    Stock::query()->where('product_id', $ctx['product']->id)->update(['qty' => 1]);
    $this->postJson($url, ['lines' => [['purchase_line_id' => $lineId, 'qty' => 2]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty' => 'Only 1 pieces of FR-PR-1 are in stock at this branch.']);

    AccountingPeriodLock::query()->create(['subscriber_id' => $ctx['subscriber']->id, 'locked_until' => '2026-06-15']);
    $this->postJson($url, ['lines' => [['purchase_line_id' => $lineId, 'qty' => 1]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['return_date' => 'Accounting period is locked until 2026-06-15.']);

    $draft = PurchaseInvoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_id' => $ctx['supplier']->id,
    ]);
    $this->postJson('/api/v1/subscriber/purchases/'.$draft->id.'/returns', ['return_date' => '2026-06-20', 'lines' => [['purchase_line_id' => $lineId, 'qty' => 1]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['purchase' => 'Only posted purchase invoices can be returned.']);

    $viewer = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'purchase_viewer',
        'name' => 'مشاهد مشتريات',
        'is_system' => false,
        'permissions' => ['purchases.view'],
    ]);
    $ctx['owner']->forceFill(['role_id' => $viewer->id])->save();
    Sanctum::actingAs($ctx['owner']->fresh(), ['subscriber']);
    $this->postJson($url, ['lines' => [['purchase_line_id' => $lineId, 'qty' => 1]]])->assertForbidden();

    $other = Subscriber::factory()->active()->create();
    app(RoleService::class)->ensureDefaults($other);
    $stranger = User::factory()->forSubscriber($other)->create([
        'all_branches' => true,
        'role_id' => Role::query()->where('subscriber_id', $other->id)->where('key', 'owner')->value('id'),
    ]);
    Sanctum::actingAs($stranger, ['subscriber']);
    $this->postJson($url, ['lines' => [['purchase_line_id' => $lineId, 'qty' => 1]]])->assertNotFound();

    expect(StockMovement::query()->where('type', 'supplier_return')->count())->toBe(0);
});
