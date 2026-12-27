<?php

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Product;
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
