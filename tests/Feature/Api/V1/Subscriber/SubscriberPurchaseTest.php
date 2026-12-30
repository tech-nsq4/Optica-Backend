<?php

use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\AuditLog;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\Subscriber\SupplierPayment;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, product: Product, supplier: Supplier}
 */
function purchaseContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);

    $category = Category::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('slug', 'frame')
        ->firstOrFail();

    $product = Product::factory()->create([
        'subscriber_id' => $subscriber->id,
        'category_id' => $category->id,
        'name' => 'Ray-Ban كلوب ماستر',
        'cost' => 38000,
        'track_stock' => true,
    ]);

    $supplier = Supplier::factory()->create([
        'subscriber_id' => $subscriber->id,
        'name' => 'Luxottica',
        'payment_terms_days' => 30,
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'product', 'supplier');
}

it('creates a draft purchase without touching stock', function () {
    $ctx = purchaseContext();

    Stock::query()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'product_id' => $ctx['product']->id,
        'qty' => 4,
        'avg_cost' => 40000,
    ]);

    $response = $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'draft',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'LX-55120',
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(10)->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 6,
                'unit_cost' => 38000,
            ],
        ],
    ])->assertCreated();

    $response
        ->assertJsonPath('data.purchase.number', 'PO-0001')
        ->assertJsonPath('data.purchase.status', 'draft')
        ->assertJsonPath('data.purchase.payment_status', 'draft')
        ->assertJsonPath('data.purchase.pieces_count', 6)
        ->assertJsonPath('data.purchase.subtotal', 228000)
        ->assertJsonPath('data.purchase.vat', 34200)
        ->assertJsonPath('data.purchase.total', 262200);

    expect(Stock::query()->where('product_id', $ctx['product']->id)->value('qty'))->toBe(4)
        ->and(StockMovement::query()->count())->toBe(0);
});

/**
 * @param  array{branch: Branch, product: Product, supplier: Supplier}  $ctx
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function purchaseDraftPayload(array $ctx, array $overrides = []): array
{
    return [
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'LX-1',
        'invoice_date' => now()->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [['product_id' => $ctx['product']->id, 'qty' => 2, 'unit_cost' => 10000]],
        ...$overrides,
    ];
}

it('edits a draft by replacing its lines and recalculating totals without touching stock', function () {
    $ctx = purchaseContext();
    $url = '/api/v1/subscriber/purchases';
    $otherProduct = Product::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'category_id' => $ctx['product']->category_id,
        'cost' => 5000,
        'track_stock' => true,
    ]);
    $draftId = $this->postJson($url, purchaseDraftPayload($ctx))->assertCreated()->json('data.purchase.id');

    $this->putJson($url.'/'.$draftId, purchaseDraftPayload($ctx, [
        'invoice_date' => now()->subDays(3)->toDateString(),
        'discount' => 1000,
        'note' => 'بعد المراجعة',
        'lines' => [
            ['product_id' => $ctx['product']->id, 'qty' => 3, 'unit_cost' => 10000],
            ['product_id' => $otherProduct->id, 'qty' => 1, 'unit_cost' => 5000],
        ],
    ]))
        ->assertOk()
        ->assertJsonPath('data.purchase.number', 'PO-0001')
        ->assertJsonPath('data.purchase.status', 'draft')
        ->assertJsonPath('data.purchase.supplier_invoice_no', 'LX-1')
        ->assertJsonPath('data.purchase.invoice_date', now()->subDays(3)->toDateString())
        ->assertJsonPath('data.purchase.note', 'بعد المراجعة')
        ->assertJsonCount(2, 'data.purchase.lines')
        ->assertJsonPath('data.purchase.pieces_count', 4)
        ->assertJsonPath('data.purchase.subtotal', 35000)
        ->assertJsonPath('data.purchase.vat', 5100)
        ->assertJsonPath('data.purchase.total', 39100)
        ->assertJsonPath('data.purchase.remaining', 39100);

    expect(StockMovement::query()->count())->toBe(0);

    $this->postJson($url.'/'.$draftId.'/post')->assertOk()->assertJsonPath('data.purchase.status', 'posted');
    expect((int) Stock::query()->where('product_id', $ctx['product']->id)->value('qty'))->toBe(3);
});

it('rejects an edit that reuses another supplier invoice number and keeps the draft unchanged', function () {
    $ctx = purchaseContext();
    $url = '/api/v1/subscriber/purchases';
    $this->postJson($url, purchaseDraftPayload($ctx))->assertCreated();
    $draftId = $this->postJson($url, purchaseDraftPayload($ctx, ['supplier_invoice_no' => 'LX-2']))->assertCreated()->json('data.purchase.id');

    $this->putJson($url.'/'.$draftId, purchaseDraftPayload($ctx))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['supplier_invoice_no']);

    $this->putJson($url.'/'.$draftId, purchaseDraftPayload($ctx, ['supplier_invoice_no' => 'LX-3', 'discount' => 999999]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['discount']);

    $draft = PurchaseInvoice::query()->findOrFail($draftId);
    expect($draft->supplier_invoice_no)->toBe('LX-2')
        ->and($draft->lines()->count())->toBe(1);
});

it('deletes a draft with its lines, logs it and frees the supplier invoice number', function () {
    $ctx = purchaseContext();
    $url = '/api/v1/subscriber/purchases';
    $draftId = $this->postJson($url, purchaseDraftPayload($ctx))->assertCreated()->json('data.purchase.id');

    $this->deleteJson($url.'/'.$draftId)->assertOk();

    $this->getJson($url.'/'.$draftId)->assertNotFound();
    $this->assertDatabaseMissing('purchase_lines', ['purchase_invoice_id' => $draftId]);
    expect(AuditLog::query()->where('action', 'purchase.draft_deleted')->where('subject_id', $draftId)->first()?->before['number'])->toBe('PO-0001');

    $this->postJson($url, purchaseDraftPayload($ctx))->assertCreated();
});

it('does not edit or delete a posted purchase', function () {
    $ctx = purchaseContext();
    $url = '/api/v1/subscriber/purchases';
    $id = $this->postJson($url, purchaseDraftPayload($ctx, ['status' => 'posted']))->assertCreated()->json('data.purchase.id');

    $this->putJson($url.'/'.$id, purchaseDraftPayload($ctx))
        ->assertUnprocessable()
        ->assertJsonPath('errors.purchase.0', 'Only draft purchase invoices can be edited.');
    $this->deleteJson($url.'/'.$id)
        ->assertUnprocessable()
        ->assertJsonPath('errors.purchase.0', 'Only draft purchase invoices can be deleted.');

    expect(PurchaseInvoice::query()->findOrFail($id)->status)->toBe(PurchaseInvoiceStatus::Posted);
});

it('hides purchases of other shops and branches from every action', function () {
    $ctx = purchaseContext();
    $url = '/api/v1/subscriber/purchases';
    $draftId = $this->postJson($url, purchaseDraftPayload($ctx))->assertCreated()->json('data.purchase.id');
    $otherBranch = Branch::factory()->create(['subscriber_id' => $ctx['user']->subscriber_id, 'code' => 'B2']);
    $branchUser = User::factory()->forSubscriber($ctx['user']->subscriber)->create([
        'all_branches' => false,
        'default_branch_id' => $otherBranch->id,
    ]);
    $foreigner = User::factory()->forSubscriber(Subscriber::factory()->active()->create())->create(['all_branches' => true]);

    foreach ([$branchUser, $foreigner] as $outsider) {
        Sanctum::actingAs($outsider, ['subscriber']);
        $this->getJson($url.'/'.$draftId)->assertNotFound();
        $this->postJson($url.'/'.$draftId.'/post')->assertNotFound();
        $this->deleteJson($url.'/'.$draftId)->assertNotFound();
    }

    expect(PurchaseInvoice::query()->whereKey($draftId)->exists())->toBeTrue();
});

it('reports the nearest due date among unpaid purchases that have one', function () {
    $ctx = purchaseContext();
    $url = '/api/v1/subscriber/purchases';
    $dueDate = now()->addDays(5)->toDateString();
    $this->postJson($url, purchaseDraftPayload($ctx, ['status' => 'posted']))->assertCreated();
    $this->postJson($url, purchaseDraftPayload($ctx, ['status' => 'posted', 'supplier_invoice_no' => 'LX-2', 'due_date' => $dueDate]))->assertCreated();

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.kpis.unpaid_count', 2)
        ->assertJsonPath('data.kpis.nearest_due.due_date', $dueDate);
});

it('posts a purchase to stock and updates weighted average cost', function () {
    $ctx = purchaseContext();

    Stock::query()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'product_id' => $ctx['product']->id,
        'qty' => 4,
        'avg_cost' => 40000,
    ]);

    $create = $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'draft',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'SI-200',
        'invoice_date' => now()->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 6,
                'unit_cost' => 38000,
            ],
        ],
    ])->assertCreated();

    $id = $create->json('data.purchase.id');

    $this->postJson('/api/v1/subscriber/purchases/'.$id.'/post')
        ->assertOk()
        ->assertJsonPath('data.purchase.status', 'posted')
        ->assertJsonPath('data.purchase.payment_status', 'unpaid');

    $stock = Stock::query()
        ->where('branch_id', $ctx['branch']->id)
        ->where('product_id', $ctx['product']->id)
        ->firstOrFail();

    expect($stock->qty)->toBe(10)
        ->and($stock->avg_cost)->toBe(38800);

    expect(StockMovement::query()
        ->where('product_id', $ctx['product']->id)
        ->where('type', StockMovementType::Receipt->value)
        ->where('reference_type', 'purchase_invoice')
        ->count())->toBe(1);
});

it('creates a posted purchase with inclusive prices and records a payment', function () {
    $ctx = purchaseContext();

    // 11500 inclusive @ 15% => exclusive unit 10000
    $response = $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'posted',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'INC-1',
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(30)->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'inclusive',
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 2,
                'unit_cost' => 11500,
            ],
        ],
        'payment' => [
            'amount' => 10000,
            'method' => 'transfer',
            'reference' => 'TRX-1',
        ],
    ])->assertCreated();

    $response
        ->assertJsonPath('data.purchase.status', 'posted')
        ->assertJsonPath('data.purchase.subtotal', 20000)
        ->assertJsonPath('data.purchase.vat', 3000)
        ->assertJsonPath('data.purchase.total', 23000)
        ->assertJsonPath('data.purchase.paid', 10000)
        ->assertJsonPath('data.purchase.remaining', 13000)
        ->assertJsonPath('data.purchase.payment_status', 'partial');

    expect(SupplierPayment::query()->count())->toBe(1)
        ->and(Stock::query()->where('product_id', $ctx['product']->id)->value('qty'))->toBe(2);
});

it('rejects duplicate supplier invoice numbers and pays remaining balance', function () {
    $ctx = purchaseContext();

    $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'posted',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'DUP-1',
        'invoice_date' => now()->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 1,
                'unit_cost' => 10000,
            ],
        ],
    ])->assertCreated();

    $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'draft',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'DUP-1',
        'invoice_date' => now()->toDateString(),
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 1,
                'unit_cost' => 10000,
            ],
        ],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['supplier_invoice_no']);

    $purchase = PurchaseInvoice::query()->firstOrFail();

    $this->postJson('/api/v1/subscriber/purchases/'.$purchase->id.'/payments', [
        'amount' => 11500,
        'method' => 'cash',
    ])
        ->assertOk()
        ->assertJsonPath('data.purchase.payment_status', 'paid')
        ->assertJsonPath('data.purchase.remaining', 0);
});

it('lists purchases with kpis and supports payment status filters', function () {
    $ctx = purchaseContext();

    $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'posted',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'L-1',
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(5)->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 1,
                'unit_cost' => 10000,
            ],
        ],
    ])->assertCreated();

    $this->postJson('/api/v1/subscriber/purchases', [
        'status' => 'draft',
        'supplier_id' => $ctx['supplier']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_invoice_no' => 'L-2',
        'invoice_date' => now()->toDateString(),
        'tax_rate' => 15,
        'price_mode' => 'exclusive',
        'lines' => [
            [
                'product_id' => $ctx['product']->id,
                'qty' => 1,
                'unit_cost' => 20000,
            ],
        ],
    ])->assertCreated();

    $this->getJson('/api/v1/subscriber/purchases?status=unpaid')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.kpis.due_to_suppliers', 11500)
        ->assertJsonPath('data.kpis.unpaid_count', 1);

    $this->getJson('/api/v1/subscriber/purchases?status=draft')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.purchases.0.status', PurchaseInvoiceStatus::Draft->value);

    $this->getJson('/api/v1/subscriber/purchases?q=Luxottica')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('creates suppliers with vat and payment terms', function () {
    purchaseContext();

    $this->postJson('/api/v1/subscriber/suppliers', [
        'name' => 'Zeiss Vision Care',
        'phone' => '0114778200',
        'vat_number' => '300988120400003',
        'payment_terms_days' => 15,
        'notes' => 'عدسات طبية',
    ])
        ->assertCreated()
        ->assertJsonPath('data.supplier.vat_number', '300988120400003')
        ->assertJsonPath('data.supplier.payment_terms_days', 15);
});
