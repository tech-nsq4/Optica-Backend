<?php

use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, branch: Branch, product: Product, category: Category}
 */
function reportContext(): array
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

it('returns sales report with category and top products', function () {
    $ctx = reportContext();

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
        'paid' => 69000,
        'issued_at' => now(),
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $sale->id,
        'product_id' => $ctx['product']->id,
        'name' => $ctx['product']->name,
        'sku' => $ctx['product']->sku,
        'qty' => 1,
        'unit_price' => 60000,
        'taxable' => 60000,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 9000,
        'total' => 69000,
    ]);

    $credit = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'cashier_id' => $ctx['user']->id,
        'type' => InvoiceType::Credit,
        'original_invoice_id' => $sale->id,
        'gross' => 10000,
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
        'paid' => 11500,
        'issued_at' => now(),
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $credit->id,
        'product_id' => $ctx['product']->id,
        'name' => $ctx['product']->name,
        'sku' => $ctx['product']->sku,
        'qty' => 1,
        'unit_price' => 10000,
        'taxable' => 10000,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 1500,
        'total' => 11500,
    ]);

    Order::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'lab_id' => null,
        'stage' => OrderStage::Delivered,
        'created_at' => now()->subDays(3),
        'delivered_at' => now(),
    ]);

    $this->getJson('/api/v1/subscriber/reports/sales?preset=month')
        ->assertOk()
        ->assertJsonPath('data.tab', 'sales')
        ->assertJsonPath('data.kpis.net_sales', 57500)
        ->assertJsonPath('data.kpis.invoice_count', 1)
        ->assertJsonPath('data.kpis.credit_note_count', 1)
        ->assertJsonPath('data.kpis.glasses_delivered', 1)
        ->assertJsonPath('data.by_category.0.slug', 'frame')
        ->assertJsonPath('data.top_products.0.name', 'Ray-Ban كلوب ماستر');
});

it('returns vat staff and stock tabs', function () {
    $ctx = reportContext();

    $sale = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'cashier_id' => $ctx['user']->id,
        'type' => InvoiceType::Sale,
        'gross' => 10000,
        'discount' => 500,
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
        'issued_at' => now(),
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $sale->id,
        'product_id' => $ctx['product']->id,
        'taxable' => 10000,
        'vat_category' => VatCategory::Standard,
        'vat' => 1500,
        'total' => 11500,
        'qty' => 1,
    ]);

    Stock::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'product_id' => $ctx['product']->id,
        'qty' => 2,
        'avg_cost' => 38000,
    ]);

    $this->getJson('/api/v1/subscriber/reports/vat?preset=month')
        ->assertOk()
        ->assertJsonPath('data.summary.0.code', '1')
        ->assertJsonPath('data.summary.0.amount', 10000)
        ->assertJsonPath('data.summary.0.vat', 1500)
        ->assertJsonPath('data.summary.3.code', '6');

    $this->getJson('/api/v1/subscriber/reports/staff?preset=month')
        ->assertOk()
        ->assertJsonPath('data.staff.0.name', 'سلطان العمري')
        ->assertJsonPath('data.staff.0.invoice_count', 1)
        ->assertJsonPath('data.staff.0.sales_total', 11500);

    $this->getJson('/api/v1/subscriber/reports/stock')
        ->assertOk()
        ->assertJsonPath('data.kpis.valuation_cost', 76000)
        ->assertJsonPath('data.kpis.low_stock_count', 1)
        ->assertJsonPath('data.low_stock.0.sku', $ctx['product']->sku);
});

it('exports accountant csv for the period', function () {
    $ctx = reportContext();

    $sale = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => InvoiceType::Sale,
        'number' => 'INV-9001',
        'total' => 11500,
        'issued_at' => now(),
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $sale->id,
        'product_id' => $ctx['product']->id,
        'sku' => 'FR-TEST',
        'name' => 'Test Frame',
        'qty' => 1,
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
        'vat_category' => VatCategory::Standard,
    ]);

    $response = $this->postJson('/api/v1/subscriber/reports/export', [
        'type' => 'accountant',
        'preset' => 'month',
    ]);

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
    expect($response->streamedContent())->toContain('INV-9001')
        ->and($response->streamedContent())->toContain('FR-TEST');
});

it('rejects unknown report tabs', function () {
    reportContext();

    $this->getJson('/api/v1/subscriber/reports/unknown-tab')
        ->assertUnprocessable();
});
