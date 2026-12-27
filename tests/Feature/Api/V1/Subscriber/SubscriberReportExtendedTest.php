<?php

use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\PurchasePriceMode;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, branch: Branch, product: Product, category: Category}
 */
function extendedReportContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $category = Category::factory()->frame()->create(['subscriber_id' => $subscriber->id]);
    $product = Product::factory()->create([
        'subscriber_id' => $subscriber->id,
        'category_id' => $category->id,
        'name' => 'Ray-Ban كلوب ماستر',
        'cost' => 38000,
        'price' => 69000,
        'track_stock' => true,
        'min_stock' => 5,
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'سلطان العمري',
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'subscriber', 'branch', 'product', 'category');
}

it('returns branches payments products categories and daily sales', function () {
    $ctx = extendedReportContext();

    $sale = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'cashier_id' => $ctx['user']->id,
        'type' => InvoiceType::Sale,
        'gross' => 60000,
        'discount' => 0,
        'taxable' => 60000,
        'vat' => 9000,
        'total' => 69000,
        'insurance_share' => 0,
        'paid' => 69000,
        'issued_at' => now(),
    ]);

    InvoiceLine::query()->create([
        'invoice_id' => $sale->id,
        'product_id' => $ctx['product']->id,
        'name' => $ctx['product']->name,
        'sku' => $ctx['product']->sku,
        'qty' => 1,
        'unit_price' => 60000,
        'unit_cost' => 38000,
        'discount' => 0,
        'taxable' => 60000,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 9000,
        'total' => 69000,
        'sort' => 1,
    ]);

    Payment::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'invoice_id' => $sale->id,
        'method' => PaymentMethod::Mada,
        'amount' => 69000,
        'status' => PaymentStatus::Captured,
        'user_id' => $ctx['user']->id,
    ]);

    $this->getJson('/api/v1/subscriber/reports/branches?preset=month')
        ->assertOk()
        ->assertJsonPath('data.branches.0.name', 'العليا')
        ->assertJsonPath('data.branches.0.sales', 69000);

    $this->getJson('/api/v1/subscriber/reports/payments?preset=month')
        ->assertOk()
        ->assertJsonPath('data.payments.0.method', 'mada')
        ->assertJsonPath('data.payments.0.net', 69000);

    $this->getJson('/api/v1/subscriber/reports/products?preset=month')
        ->assertOk()
        ->assertJsonPath('data.products.0.name', 'Ray-Ban كلوب ماستر')
        ->assertJsonPath('data.products.0.sold', 1);

    $this->getJson('/api/v1/subscriber/reports/categories?preset=month')
        ->assertOk()
        ->assertJsonPath('data.categories.0.slug', 'frame');

    $this->getJson('/api/v1/subscriber/reports/sales?preset=month')
        ->assertOk()
        ->assertJsonPath('data.summary.net', 69000)
        ->assertJsonPath('data.daily.0.day', now('Asia/Riyadh')->startOfMonth()->toDateString());
});

it('returns costs movements as_of orders insurance and vat input', function () {
    $ctx = extendedReportContext();

    Stock::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'product_id' => $ctx['product']->id,
        'qty' => 3,
        'avg_cost' => 38000,
    ]);

    $sale = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'cashier_id' => $ctx['user']->id,
        'type' => InvoiceType::Sale,
        'gross' => 60000,
        'taxable' => 60000,
        'vat' => 9000,
        'total' => 69000,
        'issued_at' => now(),
    ]);

    InvoiceLine::query()->create([
        'invoice_id' => $sale->id,
        'product_id' => $ctx['product']->id,
        'name' => $ctx['product']->name,
        'sku' => $ctx['product']->sku,
        'qty' => 1,
        'unit_price' => 60000,
        'unit_cost' => 38000,
        'discount' => 0,
        'taxable' => 60000,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 9000,
        'total' => 69000,
        'sort' => 1,
    ]);

    StockMovement::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'product_id' => $ctx['product']->id,
        'qty' => -1,
        'type' => StockMovementType::Sale,
        'unit_cost' => 38000,
        'user_id' => $ctx['user']->id,
        'created_at' => now(),
    ]);

    Order::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'stage' => OrderStage::Ready,
        'total' => 50000,
        'deposit' => 10000,
        'insurance_share' => 0,
        'due_at' => now()->addDays(2)->toDateString(),
        'cashier_id' => $ctx['user']->id,
    ]);

    $supplier = Supplier::factory()->create(['subscriber_id' => $ctx['subscriber']->id]);
    PurchaseInvoice::factory()->posted()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'supplier_id' => $supplier->id,
        'invoice_date' => now()->toDateString(),
        'status' => PurchaseInvoiceStatus::Posted,
        'price_mode' => PurchasePriceMode::Exclusive,
        'subtotal' => 10000,
        'discount' => 0,
        'vat' => 1500,
        'total' => 11500,
        'posted_at' => now(),
    ]);

    $this->getJson('/api/v1/subscriber/reports/profits?preset=month')
        ->assertOk()
        ->assertJsonPath('data.tab', 'profits')
        ->assertJsonPath('data.sales', 60000)
        ->assertJsonPath('data.cost', 38000)
        ->assertJsonPath('data.profit', 22000)
        ->assertJsonPath('data.complete_profit', true)
        ->assertJsonPath('data.net_profit', 22000)
        ->assertJsonPath('data.unknown_lines', 0)
        ->assertJsonPath('data.lines.0.name', 'Ray-Ban كلوب ماستر');

    $export = $this->postJson('/api/v1/subscriber/reports/export', [
        'type' => 'profits',
        'preset' => 'month',
    ]);
    $export->assertOk();
    expect($export->headers->get('content-type'))->toContain('text/csv')
        ->and($export->streamedContent())->toContain('Ray-Ban');

    $this->getJson('/api/v1/subscriber/reports/movements?preset=month')
        ->assertOk()
        ->assertJsonPath('data.movements.0.delta', -1);

    $this->getJson('/api/v1/subscriber/reports/as_of')
        ->assertOk()
        ->assertJsonPath('data.as_of.0.stock', 3)
        ->assertJsonPath('data.as_of.0.cost_value', 114000);

    $this->getJson('/api/v1/subscriber/reports/orders?preset=month')
        ->assertOk()
        ->assertJsonPath('data.orders.0.status', 'ready')
        ->assertJsonPath('data.orders.0.balance', 40000);

    $this->getJson('/api/v1/subscriber/reports/insurance?preset=month')
        ->assertOk()
        ->assertJsonPath('data.insurers', [])
        ->assertJsonStructure(['data' => ['customer_statements']]);

    $this->getJson('/api/v1/subscriber/reports/vat?preset=month')
        ->assertOk()
        ->assertJsonPath('data.totals.input.purchases_vat', 1500)
        ->assertJsonPath('data.totals.payable', 7500);
});
