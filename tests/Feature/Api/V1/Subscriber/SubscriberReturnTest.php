<?php

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{
 *     user: User,
 *     branch: Branch,
 *     customer: Customer,
 *     product: Product,
 *     lens: Product,
 *     invoice: Invoice,
 *     frameLine: InvoiceLine,
 *     lensLine: InvoiceLine
 * }
 */
function returnContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    $frameCategoryId = (int) $subscriber->categories()->where('slug', 'frame')->value('id');
    $lensCategoryId = (int) $subscriber->categories()->where('slug', 'lens')->value('id');
    $brand = Brand::factory()->create(['subscriber_id' => $subscriber->id, 'name' => 'Lindberg']);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => $frameCategoryId,
        'brand_id' => $brand->id,
        'name' => 'Lindberg إير تيتانيوم',
        'sku' => 'FR-LB-1',
        'price' => 170710,
        'cost' => 90000,
        'track_stock' => true,
        'made_to_order' => false,
    ]);

    $lens = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => $lensCategoryId,
        'brand_id' => $brand->id,
        'name' => 'Zeiss 1.67 BlueGuard',
        'sku' => 'LN-ZS-167',
        'price' => 50000,
        'cost' => 20000,
        'track_stock' => false,
        'made_to_order' => true,
    ]);

    Stock::query()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'qty' => 4,
        'avg_cost' => 90000,
    ]);

    // Frame 1707.10 + VAT 256.07 = 1963.17; lens 500 + VAT 75 = 575; insurance 800
    $invoice = Invoice::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'number' => 'INV-B1-000232',
        'type' => InvoiceType::Sale,
        'gross' => 220710,
        'discount' => 0,
        'taxable' => 220710,
        'vat' => 33107,
        'total' => 253817,
        'insurance_share' => 80000,
        'paid' => 87100,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $user->id,
    ]);

    $frameLine = InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'product_id' => $product->id,
        'sku' => $product->sku,
        'name' => $product->name,
        'qty' => 1,
        'unit_price' => 170710,
        'discount' => 0,
        'taxable' => 170710,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 25607,
        'total' => 196317,
        'sort' => 1,
    ]);

    $lensLine = InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'product_id' => $lens->id,
        'sku' => $lens->sku,
        'name' => $lens->name,
        'qty' => 1,
        'unit_price' => 50000,
        'discount' => 0,
        'taxable' => 50000,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 7500,
        'total' => 57500,
        'sort' => 2,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'customer', 'product', 'lens', 'invoice', 'frameLine', 'lensLine');
}

/**
 * Turns the context invoice into a fully paid two-frame sale (2 x 115.00) collected by the given payments.
 *
 * @param  array{user: User, invoice: Invoice, frameLine: InvoiceLine, lensLine: InvoiceLine}  $ctx
 * @param  array<string, int>  $payments
 */
function payReturnInvoice(array $ctx, array $payments): void
{
    $ctx['lensLine']->delete();
    $ctx['frameLine']->update([
        'qty' => 2,
        'unit_price' => 10000,
        'taxable' => 20000,
        'vat' => 3000,
        'total' => 23000,
    ]);
    $ctx['invoice']->update([
        'gross' => 20000,
        'taxable' => 20000,
        'vat' => 3000,
        'total' => 23000,
        'insurance_share' => 0,
        'paid' => array_sum($payments),
        'payment_status' => InvoicePaymentStatus::Paid,
    ]);

    foreach ($payments as $method => $amount) {
        Payment::query()->create([
            'subscriber_id' => $ctx['invoice']->subscriber_id,
            'invoice_id' => $ctx['invoice']->id,
            'method' => $method,
            'amount' => $amount,
            'status' => PaymentStatus::Captured,
            'user_id' => $ctx['user']->id,
        ]);
    }
}

/**
 * @param  array{invoice: Invoice, frameLine: InvoiceLine}  $ctx
 * @return array<string, mixed>
 */
function frameReturnPayload(array $ctx, int $qty, string $refundMethod): array
{
    return [
        'lines' => [['invoice_line_id' => $ctx['frameLine']->id, 'qty' => $qty, 'restock' => true]],
        'reason' => 'changed_mind',
        'refund_method' => $refundMethod,
    ];
}

/**
 * @param  list<string>  $permissions
 */
function returnClerk(Subscriber $subscriber, array $permissions, int $maxReturnAmount = 0): User
{
    $role = Role::query()->create([
        'subscriber_id' => $subscriber->id,
        'key' => 'return_clerk',
        'name' => 'موظف مرتجعات',
        'is_system' => false,
        'permissions' => $permissions,
    ]);
    $role->limits()->create([
        'max_discount_pct' => 0,
        'max_return_amount' => $maxReturnAmount,
        'invoice_days' => 0,
    ]);

    return User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'role_id' => $role->id,
    ]);
}

/**
 * @return array<string, int>
 */
function refundedByMethod(int $creditNoteId): array
{
    return Payment::query()
        ->where('invoice_id', $creditNoteId)
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (Payment $payment): array => [$payment->method->value => (int) $payment->amount])
        ->all();
}

it('refunds a card sale to the card when the original method is chosen', function () {
    $ctx = returnContext();
    payReturnInvoice($ctx, ['card' => 23000]);

    $creditId = $this->postJson(
        '/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes',
        frameReturnPayload($ctx, 1, 'original'),
    )->assertCreated()->json('data.invoice.id');

    expect(refundedByMethod($creditId))->toBe(['card' => 11500]);
});

it('refunds cash from the drawer for a card sale when cash is chosen', function () {
    $ctx = returnContext();
    payReturnInvoice($ctx, ['card' => 23000]);

    $creditId = $this->postJson(
        '/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes',
        frameReturnPayload($ctx, 1, 'cash'),
    )->assertCreated()->json('data.invoice.id');

    expect(refundedByMethod($creditId))->toBe(['cash' => 11500]);
});

it('never refunds a method more than it collected across partial returns', function () {
    $ctx = returnContext();
    payReturnInvoice($ctx, ['mada' => 15000, 'cash' => 8000]);
    $url = '/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes';

    $firstId = $this->postJson($url, frameReturnPayload($ctx, 1, 'original'))->assertCreated()->json('data.invoice.id');
    $secondId = $this->postJson($url, frameReturnPayload($ctx, 1, 'original'))->assertCreated()->json('data.invoice.id');

    expect(refundedByMethod($firstId))->toBe(['mada' => 11500])
        ->and(refundedByMethod($secondId))->toBe(['mada' => 3500, 'cash' => 8000])
        ->and($ctx['invoice']->fresh()->payment_status)->toBe(InvoicePaymentStatus::Refunded);

    $this->postJson($url, frameReturnPayload($ctx, 1, 'original'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.qty']);
});

it('refunds from cash when the sale has no recorded payments', function () {
    $ctx = returnContext();
    payReturnInvoice($ctx, []);
    $ctx['invoice']->update(['paid' => 23000]);

    $creditId = $this->postJson(
        '/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes',
        frameReturnPayload($ctx, 1, 'original'),
    )->assertCreated()->json('data.invoice.id');

    expect(refundedByMethod($creditId))->toBe(['cash' => 11500]);
});

it('requires the cash refund permission when the original method is cash', function () {
    $ctx = returnContext();
    payReturnInvoice($ctx, ['cash' => 23000]);
    Sanctum::actingAs(returnClerk($ctx['user']->subscriber, ['returns.create', 'invoices.view']), ['subscriber']);

    $this->postJson(
        '/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes',
        frameReturnPayload($ctx, 1, 'original'),
    )->assertUnprocessable()->assertJsonValidationErrors(['refund_method']);

    expect(Invoice::query()->where('type', InvoiceType::Credit->value)->count())->toBe(0);
});

it('returns the approval limit of the current role', function () {
    $ctx = returnContext();
    Sanctum::actingAs(returnClerk($ctx['user']->subscriber, ['returns.create'], 30000), ['subscriber']);

    $this->getJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/return')
        ->assertOk()
        ->assertJsonPath('data.requires_approval_above', 30000);
});

it('lists the credit notes of an invoice for its shop only', function () {
    $ctx = returnContext();
    payReturnInvoice($ctx, ['cash' => 23000]);
    $url = '/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes';

    $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.invoices');

    $this->postJson($url, frameReturnPayload($ctx, 1, 'cash'))->assertCreated();

    $this->getJson($url)
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.number', 'CN-B1-000001')
        ->assertJsonPath('data.invoices.0.type', 'credit');

    $foreign = Invoice::factory()->create(['number' => 'INV-FOREIGN']);

    $this->getJson('/api/v1/subscriber/invoices/'.$foreign->id.'/credit-notes')->assertNotFound();
});

it('returns return context with remaining quantities', function () {
    $ctx = returnContext();

    $this->getJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/return')
        ->assertOk()
        ->assertJsonPath('data.invoice.number', 'INV-B1-000232')
        ->assertJsonPath('data.already_refunded', 0)
        ->assertJsonPath('data.paid', 87100)
        ->assertJsonPath('data.insurance_share', 80000)
        ->assertJsonPath('data.requires_approval_above', 100000)
        ->assertJsonPath('data.lines.0.invoice_line_id', $ctx['frameLine']->id)
        ->assertJsonPath('data.lines.0.remaining_qty', 1)
        ->assertJsonPath('data.lines.0.made_to_order', false)
        ->assertJsonPath('data.lines.1.made_to_order', true)
        ->assertJsonPath('data.lines.1.returnable', true);
});

it('issues a credit note, restocks, and refunds the customer share', function () {
    $ctx = returnContext();

    // Frame return 196317; insurance_part = round(196317 * 80000 / 253817) = 61896
    // customer share = 196317 - 61896 = 134421; refund = min(134421, 87100) = 87100
    $response = $this->postJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes', [
        'lines' => [
            ['invoice_line_id' => $ctx['frameLine']->id, 'qty' => 1, 'restock' => true],
        ],
        'reason' => 'frame_not_suitable',
        'note' => 'الإطار ضيق',
        'refund_method' => 'cash',
        'approval_pin' => '1234',
    ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.type', 'credit')
        ->assertJsonPath('data.invoice.number', 'CN-B1-000001')
        ->assertJsonPath('data.invoice.original_invoice_id', $ctx['invoice']->id)
        ->assertJsonPath('data.invoice.return_reason', 'frame_not_suitable')
        ->assertJsonPath('data.invoice.taxable', 170710)
        ->assertJsonPath('data.invoice.vat', 25607)
        ->assertJsonPath('data.invoice.total', 196317)
        ->assertJsonPath('data.invoice.paid', 87100)
        ->assertJsonPath('data.invoice.payment_status', 'refunded');

    expect((int) Stock::query()->where('product_id', $ctx['product']->id)->where('branch_id', $ctx['branch']->id)->value('qty'))->toBe(5)
        ->and(StockMovement::query()->where('type', StockMovementType::Return->value)->where('product_id', $ctx['product']->id)->count())->toBe(1)
        ->and($ctx['invoice']->fresh()->payment_status)->toBe(InvoicePaymentStatus::Refunded);

    $this->getJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/return')
        ->assertOk()
        ->assertJsonPath('data.lines.0.returned_qty', 1)
        ->assertJsonPath('data.lines.0.remaining_qty', 0)
        ->assertJsonPath('data.already_refunded', 87100);
});

it('rejects made-to-order returns unless manufacturing defect', function () {
    $ctx = returnContext();

    $this->postJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes', [
        'lines' => [
            ['invoice_line_id' => $ctx['lensLine']->id, 'qty' => 1, 'restock' => false],
        ],
        'reason' => 'changed_mind',
        'refund_method' => 'cash',
    ])->assertUnprocessable();

    $this->postJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes', [
        'lines' => [
            ['invoice_line_id' => $ctx['lensLine']->id, 'qty' => 1, 'restock' => false],
        ],
        'reason' => 'manufacturing_defect',
        'refund_method' => 'cash',
        'approval_pin' => '1234',
    ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.return_reason', 'manufacturing_defect')
        ->assertJsonPath('data.invoice.type', 'credit');
});

it('skips restock when restock is false and requires approval pin above threshold', function () {
    $ctx = returnContext();

    $this->postJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes', [
        'lines' => [
            ['invoice_line_id' => $ctx['frameLine']->id, 'qty' => 1, 'restock' => false],
        ],
        'reason' => 'order_error',
        'refund_method' => 'original',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['approval_pin']);

    $this->postJson('/api/v1/subscriber/invoices/'.$ctx['invoice']->id.'/credit-notes', [
        'lines' => [
            ['invoice_line_id' => $ctx['frameLine']->id, 'qty' => 1, 'restock' => false],
        ],
        'reason' => 'order_error',
        'refund_method' => 'original',
        'approval_pin' => '9999',
    ])->assertCreated();

    expect((int) Stock::query()->where('product_id', $ctx['product']->id)->where('branch_id', $ctx['branch']->id)->value('qty'))->toBe(4)
        ->and(StockMovement::query()->where('type', StockMovementType::Return->value)->count())->toBe(0);
});
