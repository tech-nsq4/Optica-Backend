<?php

use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\ProductImport;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\Subscriber\SupplierPayment;
use App\Models\Subscriber\Transfer;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, product: Product, supplier: Supplier, today: string, yesterday: string}
 */
function periodLockContext(bool $autoJournal = false): array
{
    $factory = Subscriber::factory()->active();
    $subscriber = ($autoJournal ? $factory->withAutoJournal() : $factory)->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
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
    $supplier = Supplier::factory()->create(['subscriber_id' => $subscriber->id]);

    Sanctum::actingAs($owner, ['subscriber']);

    $today = now('Asia/Riyadh')->toDateString();
    $yesterday = now('Asia/Riyadh')->subDay()->toDateString();

    return compact('subscriber', 'branch', 'otherBranch', 'owner', 'product', 'supplier', 'today', 'yesterday');
}

function lockPeriodUntil(Subscriber $subscriber, string $date): void
{
    AccountingPeriodLock::query()->updateOrCreate(['subscriber_id' => $subscriber->id], ['locked_until' => $date]);
}

/**
 * @param  array<string, mixed>  $ctx
 * @return array<string, mixed>
 */
function periodLockSalePayload(array $ctx, ?string $key = null): array
{
    return [
        'idempotency_key' => $key ?? (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'lines' => [['product_id' => $ctx['product']->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 57500]],
    ];
}

/**
 * @param  array<string, mixed>  $ctx
 * @return array<string, mixed>
 */
function periodLockPurchasePayload(array $ctx, string $date, string $status): array
{
    return [
        'status' => $status,
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'invoice_date' => $date,
        'lines' => [['product_id' => $ctx['product']->id, 'qty' => 2, 'unit_cost' => 10000]],
    ];
}

it('blocks a sale when today is locked and allows it when the lock ends yesterday', function (bool $autoJournal) {
    $ctx = periodLockContext($autoJournal);

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);
    $this->postJson('/api/v1/subscriber/sales', periodLockSalePayload($ctx))
        ->assertUnprocessable()
        ->assertJsonPath('errors.period.0', 'Accounting period is locked until '.$ctx['today'].'.');

    expect(Invoice::query()->count())->toBe(0)
        ->and(JournalEntry::query()->count())->toBe(0)
        ->and((int) Stock::query()->where('product_id', $ctx['product']->id)->value('qty'))->toBe(10);

    lockPeriodUntil($ctx['subscriber'], $ctx['yesterday']);
    $this->postJson('/api/v1/subscriber/sales', periodLockSalePayload($ctx))->assertCreated();
})->with(['auto journal off' => false, 'auto journal on' => true]);

it('uses the riyadh day when utc is still on the locked day', function () {
    $this->travelTo('2026-03-31 22:30:00');
    $ctx = periodLockContext();

    lockPeriodUntil($ctx['subscriber'], '2026-03-31');

    $this->postJson('/api/v1/subscriber/sales', periodLockSalePayload($ctx))->assertCreated();
});

it('returns the saved invoice when a sale is retried after the period is locked', function () {
    $ctx = periodLockContext();
    $payload = periodLockSalePayload($ctx);
    $invoiceId = $this->postJson('/api/v1/subscriber/sales', $payload)->assertCreated()->json('data.invoice.id');

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);

    $this->postJson('/api/v1/subscriber/sales', $payload)
        ->assertSuccessful()
        ->assertJsonPath('data.invoice.id', $invoiceId);
});

it('keeps another shop selling when only one shop is locked', function () {
    $locked = periodLockContext();
    lockPeriodUntil($locked['subscriber'], $locked['today']);
    $open = periodLockContext();

    $this->postJson('/api/v1/subscriber/sales', periodLockSalePayload($open))->assertCreated();
});

it('blocks posting a purchase dated inside the locked period', function () {
    $ctx = periodLockContext();
    $url = '/api/v1/subscriber/purchases';
    lockPeriodUntil($ctx['subscriber'], $ctx['yesterday']);
    $message = 'Accounting period is locked until '.$ctx['yesterday'].'.';

    $draftId = $this->postJson($url, periodLockPurchasePayload($ctx, $ctx['yesterday'], 'draft'))
        ->assertCreated()
        ->json('data.purchase.id');

    $this->postJson($url.'/'.$draftId.'/post')
        ->assertUnprocessable()
        ->assertJsonPath('errors.invoice_date.0', $message);
    $this->postJson($url, periodLockPurchasePayload($ctx, $ctx['yesterday'], 'posted'))
        ->assertUnprocessable()
        ->assertJsonPath('errors.invoice_date.0', $message);

    expect(PurchaseInvoice::query()->count())->toBe(1)
        ->and(PurchaseInvoice::query()->findOrFail($draftId)->posted_at)->toBeNull()
        ->and((int) Stock::query()->where('product_id', $ctx['product']->id)->value('qty'))->toBe(10);

    $this->postJson($url, periodLockPurchasePayload($ctx, $ctx['today'], 'posted'))->assertCreated();
});

it('blocks supplier payments when today is locked', function () {
    $ctx = periodLockContext();
    $purchaseId = $this->postJson('/api/v1/subscriber/purchases', periodLockPurchasePayload($ctx, $ctx['yesterday'], 'posted'))
        ->assertCreated()
        ->json('data.purchase.id');
    $payment = ['amount' => 5000, 'method' => 'cash'];

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);
    $this->postJson('/api/v1/subscriber/purchases/'.$purchaseId.'/payments', $payment)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('period');
    expect(SupplierPayment::query()->count())->toBe(0);

    lockPeriodUntil($ctx['subscriber'], $ctx['yesterday']);
    $this->postJson('/api/v1/subscriber/purchases/'.$purchaseId.'/payments', $payment)->assertOk();
});

it('blocks creating, editing, moving and deleting expenses in the locked period', function () {
    $ctx = periodLockContext();
    $url = '/api/v1/subscriber/expenses';
    $payload = fn (string $date): array => [
        'branch_id' => $ctx['branch']->id,
        'expense_date' => $date,
        'category' => 'rent',
        'amount' => 10000,
        'method' => 'cash',
    ];
    $lockedId = $this->postJson($url, $payload($ctx['yesterday']))->assertCreated()->json('data.expense.id');
    $openId = $this->postJson($url, $payload($ctx['today']))->assertCreated()->json('data.expense.id');

    lockPeriodUntil($ctx['subscriber'], $ctx['yesterday']);

    $this->postJson($url, $payload($ctx['yesterday']))->assertUnprocessable()->assertJsonValidationErrors('expense_date');
    $this->putJson($url.'/'.$lockedId, ['amount' => 20000])->assertUnprocessable()->assertJsonValidationErrors('expense_date');
    $this->putJson($url.'/'.$lockedId, ['expense_date' => $ctx['today']])->assertUnprocessable()->assertJsonValidationErrors('expense_date');
    $this->putJson($url.'/'.$openId, ['expense_date' => $ctx['yesterday']])->assertUnprocessable()->assertJsonValidationErrors('expense_date');
    $this->deleteJson($url.'/'.$lockedId)->assertUnprocessable()->assertJsonValidationErrors('expense_date');

    expect(Expense::query()->count())->toBe(2)
        ->and((int) Expense::query()->findOrFail($lockedId)->amount)->toBe(10000);

    $this->getJson($url)->assertOk()->assertJsonPath('data.locked_until', $ctx['yesterday']);
    $this->putJson($url.'/'.$openId, ['amount' => 20000])->assertOk();
    $this->deleteJson($url.'/'.$openId)->assertOk();
});

it('blocks credit and debit notes when today is locked', function () {
    $ctx = periodLockContext();
    $invoiceId = $this->postJson('/api/v1/subscriber/sales', periodLockSalePayload($ctx))->assertCreated()->json('data.invoice.id');
    $lineId = Invoice::query()->findOrFail($invoiceId)->lines()->value('id');

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);

    $this->postJson('/api/v1/subscriber/invoices/'.$invoiceId.'/credit-notes', [
        'lines' => [['invoice_line_id' => $lineId, 'qty' => 1, 'restock' => true]],
        'reason' => 'frame_not_suitable',
        'refund_method' => 'cash',
    ])->assertUnprocessable()->assertJsonValidationErrors('period');
    $this->postJson('/api/v1/subscriber/invoices/'.$invoiceId.'/debit-notes', [
        'lines' => [['invoice_line_id' => $lineId, 'qty' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('period');

    expect(Invoice::query()->count())->toBe(1);
});

it('blocks collecting on delivery when today is locked but still hands over paid orders', function () {
    $ctx = periodLockContext();
    $invoice = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'total' => 100000,
        'insurance_share' => 0,
        'paid' => 60000,
    ]);
    $order = fn (int $deposit, ?int $invoiceId): Order => Order::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'invoice_id' => $invoiceId,
        'stage' => OrderStage::Ready,
        'total' => 100000,
        'deposit' => $deposit,
        'insurance_share' => 0,
    ]);
    $unpaid = $order(60000, $invoice->id);
    $paid = $order(100000, null);

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);

    $this->postJson('/api/v1/subscriber/orders/'.$unpaid->id.'/deliver', ['payments' => [['method' => 'cash', 'amount' => 40000]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('period');
    expect($unpaid->fresh()->stage)->toBe(OrderStage::Ready)
        ->and(Payment::query()->count())->toBe(0);

    $this->postJson('/api/v1/subscriber/orders/'.$paid->id.'/deliver', ['payments' => []])->assertOk();
});

it('blocks stock movements when today is locked', function () {
    $ctx = periodLockContext();
    $transferPayload = [
        'from_branch_id' => $ctx['branch']->id,
        'to_branch_id' => $ctx['otherBranch']->id,
        'items' => [['product_id' => $ctx['product']->id, 'qty' => 2]],
    ];
    $transferId = $this->postJson('/api/v1/subscriber/transfers', $transferPayload)->assertCreated()->json('data.transfer.id');
    $import = ProductImport::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'uploaded_by' => $ctx['owner']->id,
        'original_filename' => 'products.csv',
        'status' => ProductImport::STATUS_REVIEW,
        'total_rows' => 1,
        'valid_rows' => 1,
        'error_rows' => 0,
        'imported_rows' => 0,
        'rows' => [['data' => ['sku' => 'FR-LOCK', 'name' => 'Locked', 'category_slug' => 'frame', 'cost' => 1000, 'price' => 2000, 'branch_code' => 'B1', 'qty' => 3]]],
    ]);
    $product = [
        'category_id' => $ctx['product']->category_id,
        'name' => 'Clubmaster',
        'brand_name' => 'Ray-Ban',
        'price' => 69000,
        'cost' => 38000,
    ];

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);

    $requests = [
        ['transfers', $transferPayload],
        ['transfers/'.$transferId.'/receive', ['items' => [['product_id' => $ctx['product']->id, 'received_qty' => 2]]]],
        ['transfers/'.$transferId.'/cancel', []],
        ['products/'.$ctx['product']->id.'/stock', ['branch_id' => $ctx['branch']->id, 'qty' => 1, 'unit_cost' => 20000]],
        ['products', [...$product, 'sku' => 'FR-OPENING', 'opening_stock' => [['branch_id' => $ctx['branch']->id, 'qty' => 1]]]],
        ['imports/'.$import->id.'/confirm', []],
    ];
    foreach ($requests as [$path, $payload]) {
        $this->postJson('/api/v1/subscriber/'.$path, $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.period.0', 'Accounting period is locked until '.$ctx['today'].'.');
    }

    expect((int) Stock::query()->where('product_id', $ctx['product']->id)->sum('qty'))->toBe(8)
        ->and(Transfer::query()->count())->toBe(1)
        ->and(Product::query()->where('subscriber_id', $ctx['subscriber']->id)->count())->toBe(1);

    $this->postJson('/api/v1/subscriber/products', [...$product, 'sku' => 'FR-NO-STOCK'])->assertCreated();
});

it('blocks insurance collections by payment date and write offs by today', function () {
    $ctx = periodLockContext();
    $claim = fn (ClaimStatus $status): Claim => Claim::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'status' => $status,
        'amount' => 20000,
        'approved_amount' => $status === ClaimStatus::Approved ? 20000 : null,
    ]);
    $approved = $claim(ClaimStatus::Approved);
    $rejected = $claim(ClaimStatus::Rejected);
    $paymentUrl = '/api/v1/subscriber/insurance/claims/'.$approved->id.'/payment';

    lockPeriodUntil($ctx['subscriber'], $ctx['yesterday']);
    $this->postJson($paymentUrl, ['amount' => 20000, 'paid_at' => $ctx['yesterday']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('paid_at');
    $this->postJson($paymentUrl, ['amount' => 20000, 'paid_at' => $ctx['today']])->assertOk();

    lockPeriodUntil($ctx['subscriber'], $ctx['today']);
    $this->postJson('/api/v1/subscriber/insurance/claims/'.$rejected->id.'/write-off')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('period');
});
