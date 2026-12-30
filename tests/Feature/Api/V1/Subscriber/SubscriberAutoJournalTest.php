<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, product: Product}
 */
function autoJournalContext(bool $started = true): array
{
    $factory = Subscriber::factory()->active();
    $subscriber = ($started ? $factory->withAutoJournal() : $factory)->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'sku' => 'FR-AJ-1',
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

    Sanctum::actingAs($owner, ['subscriber']);

    return compact('subscriber', 'branch', 'otherBranch', 'owner', 'product');
}

/**
 * Sells one frame for 500 SAR + 15% VAT (575 SAR).
 *
 * @param  list<array<string, mixed>>  $payments
 */
function autoJournalSale(Branch $branch, Product $product, array $payments = [['method' => 'cash', 'amount' => 57500]]): TestResponse
{
    return test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => $payments,
    ]);
}

/**
 * Net movement (debit − credit) per account code across every entry of a source, reversals included.
 *
 * @return array<string, int>
 */
function postedByCode(string $sourceType, int $sourceId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query->where('source_type', $sourceType)->where('source_id', $sourceId))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return array_filter($totals, fn (int $net): bool => $net !== 0);
}

function expectBalancedEntries(): void
{
    JournalEntry::query()->with('lines')->get()->each(function (JournalEntry $entry): void {
        expect((int) $entry->lines->sum('debit'))->toBe((int) $entry->lines->sum('credit'))
            ->and((int) $entry->total)->toBe((int) $entry->lines->sum('debit'));
    });
}

it('posts a sale with revenue, output vat, collections and cost of sales', function () {
    $ctx = autoJournalContext();

    $invoiceId = autoJournalSale($ctx['branch'], $ctx['product'], [
        ['method' => 'cash', 'amount' => 30000],
        ['method' => 'mada', 'amount' => 27500, 'reference' => 'MADA-778899'],
    ])->assertCreated()->json('data.invoice.id');

    expect(postedByCode('invoice', $invoiceId))->toEqual([
        '1110' => 30000,
        '1120201' => 27500,
        '4100' => -50000,
        '2130' => -7500,
        '5010' => 20000,
        '1160' => -20000,
    ]);

    $entry = JournalEntry::query()->where('source_type', 'invoice')->where('source_id', $invoiceId)->firstOrFail();

    $this->getJson('/api/v1/subscriber/journal/entries/'.$entry->id)
        ->assertOk()
        ->assertJsonPath('data.entry.is_auto', true)
        ->assertJsonPath('data.entry.source_type', 'invoice')
        ->assertJsonPath('data.entry.branch_id', $ctx['branch']->id);

    $this->postJson('/api/v1/subscriber/journal/entries/'.$entry->id.'/void', ['reason' => 'test'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('entry');

    expectBalancedEntries();
});

it('reverses revenue and restores inventory on a restocked return', function () {
    $ctx = autoJournalContext();

    $invoiceId = autoJournalSale($ctx['branch'], $ctx['product'])->assertCreated()->json('data.invoice.id');
    $lineId = Invoice::query()->find($invoiceId)->lines()->value('id');

    $creditId = $this->postJson('/api/v1/subscriber/invoices/'.$invoiceId.'/credit-notes', [
        'lines' => [['invoice_line_id' => $lineId, 'qty' => 1, 'restock' => true]],
        'reason' => 'frame_not_suitable',
        'refund_method' => 'cash',
    ])->assertCreated()->json('data.invoice.id');

    expect(postedByCode('invoice', $creditId))->toEqual([
        '4110' => 50000,
        '2130' => 7500,
        '1110' => -57500,
        '1160' => 20000,
        '5010' => -20000,
    ]);

    expectBalancedEntries();
});

it('reads balances from the journal only and keeps auto postings out of the profit report', function () {
    $ctx = autoJournalContext();

    autoJournalSale($ctx['branch'], $ctx['product'])->assertCreated();

    $this->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $ctx['branch']->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => 'rent',
        'amount' => 10000,
        'method' => 'cash',
    ])->assertCreated();

    $cash = collect($this->getJson('/api/v1/subscriber/journal/accounts')->assertOk()->json('data.accounts'))
        ->firstWhere('code', '1110');

    expect($cash['operational'])->toBe(0)
        ->and($cash['journal_balance'])->toBe(47500)
        ->and($cash['balance'])->toBe(47500);

    $this->getJson('/api/v1/subscriber/reports/profits?preset=month')
        ->assertOk()
        ->assertJsonPath('data.journal_expenses', 0)
        ->assertJsonPath('data.journal_income', 0);
});

it('posts an expense and reverses it on update and delete', function () {
    $ctx = autoJournalContext();

    $expenseId = $this->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $ctx['branch']->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => 'rent',
        'amount' => 100000,
        'tax' => 15000,
        'method' => 'transfer',
    ])->assertCreated()->json('data.expense.id');

    expect(postedByCode('expense', $expenseId))->toEqual([
        '5120' => 100000,
        '1150202' => 15000,
        '1120204' => -115000,
    ]);

    $this->putJson('/api/v1/subscriber/expenses/'.$expenseId, ['amount' => 200000, 'tax' => 30000])->assertOk();

    expect(postedByCode('expense', $expenseId))->toEqual([
        '5120' => 200000,
        '1150202' => 30000,
        '1120204' => -230000,
    ])->and(JournalEntry::query()->where('source_type', 'expense')->whereNotNull('reverses_entry_id')->count())->toBe(1);

    $this->putJson('/api/v1/subscriber/expenses/'.$expenseId, ['description' => 'إيجار الفرع'])->assertOk();
    expect(JournalEntry::query()->where('source_type', 'expense')->count())->toBe(3);

    $this->deleteJson('/api/v1/subscriber/expenses/'.$expenseId)->assertOk();

    expect(postedByCode('expense', $expenseId))->toBe([])
        ->and(JournalEntry::query()->where('source_type', 'expense')->count())->toBe(4);

    expectBalancedEntries();
});

it('posts treasury vouchers against owner current or the chosen counter account', function () {
    $ctx = autoJournalContext();
    $today = now('Asia/Riyadh')->toDateString();
    $accountId = fn (string $code): int => (int) LedgerAccount::query()
        ->where('subscriber_id', $ctx['subscriber']->id)
        ->where('code', $code)
        ->value('id');

    $this->getJson('/api/v1/subscriber/journal/accounts')->assertOk();

    $inId = $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'kind' => 'in',
        'account' => 'cash',
        'amount' => 5000,
    ])->assertCreated()->json('data.entry.id');

    $outId = $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'kind' => 'out',
        'account' => 'cash',
        'counter_account_id' => $accountId('5120'),
        'amount' => 3000,
    ])->assertCreated()
        ->assertJsonPath('data.entry.counter_account.code', '5120')
        ->json('data.entry.id');

    $transferId = $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'kind' => 'transfer',
        'account' => 'cash',
        'target_account' => 'bank',
        'amount' => 2000,
    ])->assertCreated()->json('data.entry.id');

    expect(postedByCode('treasury_entry', $inId))->toEqual(['1110' => 5000, '3200' => -5000])
        ->and(postedByCode('treasury_entry', $outId))->toEqual(['5120' => 3000, '1110' => -3000])
        ->and(postedByCode('treasury_entry', $transferId))->toEqual(['1120204' => 2000, '1110' => -2000]);

    $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'kind' => 'in',
        'account' => 'cash',
        'counter_account_id' => $accountId('1110'),
        'amount' => 1000,
    ])->assertStatus(422)->assertJsonValidationErrors('counter_account_id');

    $this->deleteJson('/api/v1/subscriber/treasury/entries/'.$inId)->assertOk();
    expect(postedByCode('treasury_entry', $inId))->toBe([]);
});

it('moves transfers through goods in transit and books the shortage', function () {
    $ctx = autoJournalContext();

    $transferId = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['branch']->id,
        'to_branch_id' => $ctx['otherBranch']->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 3]],
    ])->assertCreated()->json('data.transfer.id');

    $this->postJson('/api/v1/subscriber/transfers/'.$transferId.'/receive', [
        'items' => [['product_id' => $ctx['product']->id, 'received_qty' => 2]],
    ])->assertOk();

    $entries = JournalEntry::query()->with('lines.account')->where('source_type', 'transfer')->orderBy('id')->get();

    expect($entries)->toHaveCount(2)
        ->and((int) $entries[0]->branch_id)->toBe($ctx['branch']->id)
        ->and((int) $entries[1]->branch_id)->toBe($ctx['otherBranch']->id)
        ->and(postedByCode('transfer', $transferId))->toEqual([
            '1160' => -20000,
            '5020' => 20000,
        ]);

    expectBalancedEntries();
});

it('values a transfer at the average cost of the sending branch without a phantom shortage', function (string $settle) {
    $ctx = autoJournalContext();
    Stock::query()->where('branch_id', $ctx['branch']->id)->where('product_id', $ctx['product']->id)->update(['avg_cost' => 24000]);

    $transferId = $this->postJson('/api/v1/subscriber/transfers', [
        'from_branch_id' => $ctx['branch']->id,
        'to_branch_id' => $ctx['otherBranch']->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 3]],
    ])->assertCreated()->json('data.transfer.id');

    expect(postedByCode('transfer', $transferId)['1160'])->toBe(-72000);

    // A purchase that lands while the goods are on the road must not change what was sent.
    Stock::query()->where('branch_id', $ctx['branch']->id)->where('product_id', $ctx['product']->id)->update(['avg_cost' => 30000]);
    $ctx['product']->update(['cost' => 26000]);

    $this->postJson('/api/v1/subscriber/transfers/'.$transferId.'/'.$settle, [
        'items' => [['product_id' => $ctx['product']->id, 'received_qty' => 3]],
    ])->assertOk();

    expect(array_filter(postedByCode('transfer', $transferId)))->toBe([]);

    if ($settle === 'receive') {
        expect((int) Stock::query()->where('branch_id', $ctx['otherBranch']->id)->where('product_id', $ctx['product']->id)->value('avg_cost'))->toBe(24000);
    }

    expectBalancedEntries();
})->with(['receive', 'cancel']);
it('posts purchases, supplier payments and quick supply against capital', function () {
    $ctx = autoJournalContext();
    $supplier = Supplier::factory()->create(['subscriber_id' => $ctx['subscriber']->id]);

    $purchaseId = $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'posted',
        'supplier_id' => $supplier->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'SI-AJ-1',
        'invoice_date' => now()->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [['product_id' => $ctx['product']->id, 'qty' => 2, 'unit_cost' => 10000]],
    ])->assertCreated()->json('data.purchase.id');

    expect(postedByCode('purchase_invoice', $purchaseId))->toEqual([
        '1160' => 20000,
        '1150202' => 3000,
        '2110' => -23000,
    ]);

    $this->postJson('/api/v1/subscriber/purchases/'.$purchaseId.'/payments', ['amount' => 23000, 'method' => 'cash'])
        ->assertOk();

    $paymentEntry = JournalEntry::query()->where('source_type', 'supplier_payment')->firstOrFail();
    expect(postedByCode('supplier_payment', (int) $paymentEntry->source_id))->toEqual(['2110' => 23000, '1110' => -23000]);

    $this->postJson('/api/v1/subscriber/products/'.$ctx['product']->id.'/stock', [
        'branch_id' => $ctx['branch']->id,
        'qty' => 4,
        'unit_cost' => 15000,
    ])->assertSuccessful();

    $supplyEntry = JournalEntry::query()->where('source_type', 'stock_movement')->firstOrFail();
    expect(postedByCode('stock_movement', (int) $supplyEntry->source_id))->toEqual(['1160' => 60000, '3100' => -60000]);

    expectBalancedEntries();
});

it('lets only the owner start auto posting once and books opening balances per branch', function () {
    $ctx = autoJournalContext(started: false);

    $invoiceId = autoJournalSale($ctx['branch'], $ctx['product'])->assertCreated()->json('data.invoice.id');
    expect(JournalEntry::query()->count())->toBe(0);

    $manager = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => true,
        'role_id' => Role::query()->create([
            'subscriber_id' => $ctx['subscriber']->id,
            'key' => 'finance_lead',
            'name' => 'مدير مالي',
            'is_system' => false,
            'permissions' => ['settings.manage', 'journal.view'],
        ])->id,
    ]);
    Sanctum::actingAs($manager, ['subscriber']);
    $this->postJson('/api/v1/subscriber/journal/auto/start')->assertForbidden();

    Sanctum::actingAs($ctx['owner'], ['subscriber']);
    $this->getJson('/api/v1/subscriber/journal/auto')->assertOk()->assertJsonPath('data.started', false);

    $this->postJson('/api/v1/subscriber/journal/auto/start')
        ->assertOk()
        ->assertJsonPath('data.started', true)
        ->assertJsonCount(1, 'data.opening_entries')
        ->assertJsonPath('data.opening_entries.0.branch_id', $ctx['branch']->id);

    expect(postedByCode('opening', $ctx['branch']->id))->toEqual([
        '1110' => 57500,
        '1160' => 180000,
        '3100' => -237500,
    ])->and(JournalEntry::query()->where('source_type', 'invoice')->where('source_id', $invoiceId)->exists())->toBeFalse();

    $this->postJson('/api/v1/subscriber/journal/auto/start')
        ->assertStatus(422)
        ->assertJsonValidationErrors('auto_journal');

    $nextInvoiceId = autoJournalSale($ctx['branch'], $ctx['product'])->assertCreated()->json('data.invoice.id');
    expect(postedByCode('invoice', $nextInvoiceId))->toHaveKey('4100', -50000);

    $cash = collect($this->getJson('/api/v1/subscriber/journal/accounts')->json('data.accounts'))->firstWhere('code', '1110');
    expect($cash['balance'])->toBe(115000);

    expectBalancedEntries();
});

it('numbers journal entries across branches without collisions', function () {
    $ctx = autoJournalContext();

    autoJournalSale($ctx['branch'], $ctx['product'])->assertCreated();

    $this->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $ctx['otherBranch']->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => 'utilities',
        'amount' => 5000,
        'method' => 'cash',
    ])->assertCreated();

    expect(JournalEntry::query()->orderBy('id')->pluck('number')->all())->toBe(['JE-0001', 'JE-0002']);
});
