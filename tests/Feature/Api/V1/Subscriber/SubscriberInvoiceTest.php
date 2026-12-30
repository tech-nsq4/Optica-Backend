<?php

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\ZatcaDocumentStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, otherBranch: Branch, customer: Customer}
 */
function invoiceContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $otherBranch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B2',
        'name' => 'التحلية',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'otherBranch', 'customer');
}

it('lists invoices with filters and page totals', function () {
    $ctx = invoiceContext();

    Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'number' => 'INV-B1-000100',
        'type' => InvoiceType::Sale,
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
        'paid' => 11500,
        'payment_status' => InvoicePaymentStatus::Paid,
        'zatca_status' => ZatcaDocumentStatus::Reported,
        'issued_at' => now()->subDay(),
        'cashier_id' => $ctx['user']->id,
    ]);

    Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['otherBranch']->id,
        'customer_id' => null,
        'number' => 'INV-B2-000050',
        'type' => InvoiceType::Sale,
        'taxable' => 20000,
        'vat' => 3000,
        'total' => 23000,
        'paid' => 10000,
        'payment_status' => InvoicePaymentStatus::Partial,
        'zatca_status' => ZatcaDocumentStatus::Failed,
        'issued_at' => now(),
        'cashier_id' => $ctx['user']->id,
    ]);

    Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'number' => 'CN-B1-000001',
        'type' => InvoiceType::Credit,
        'taxable' => 5000,
        'vat' => 750,
        'total' => 5750,
        'zatca_status' => ZatcaDocumentStatus::Pending,
        'issued_at' => now(),
        'cashier_id' => $ctx['user']->id,
    ]);

    $other = Subscriber::factory()->active()->create();
    Invoice::factory()->create([
        'subscriber_id' => $other->id,
        'branch_id' => Branch::factory()->create(['subscriber_id' => $other->id])->id,
        'number' => 'INV-OTHER-1',
    ]);

    $this->getJson('/api/v1/subscriber/invoices')
        ->assertOk()
        ->assertJsonCount(3, 'data.invoices')
        ->assertJsonPath('data.page_totals.taxable', 25000)
        ->assertJsonPath('data.page_totals.vat', 3750)
        ->assertJsonPath('data.page_totals.total', 28750)
        ->assertJsonPath('meta.total', 3);

    $this->getJson('/api/v1/subscriber/invoices?type=credit')
        ->assertOk()
        ->assertJsonPath('data.page_totals.total', -5750);

    $this->getJson('/api/v1/subscriber/invoices?type=sale')
        ->assertOk()
        ->assertJsonCount(2, 'data.invoices');

    $this->getJson('/api/v1/subscriber/invoices?zatca=issue')
        ->assertOk()
        ->assertJsonCount(2, 'data.invoices');

    $this->getJson('/api/v1/subscriber/invoices?q=سارة')
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.number', 'INV-B1-000100');

    $this->getJson('/api/v1/subscriber/invoices?branch_id='.$ctx['otherBranch']->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.branch.code', 'B2');
});

it('shows invoice details for the shop only', function () {
    $ctx = invoiceContext();

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'number' => 'INV-B1-000232',
        'cashier_id' => $ctx['user']->id,
    ]);

    $this->getJson('/api/v1/subscriber/invoices/'.$invoice->id)
        ->assertOk()
        ->assertJsonPath('data.invoice.number', 'INV-B1-000232')
        ->assertJsonPath('data.invoice.customer.name', 'سارة العتيبي')
        ->assertJsonPath('data.invoice.branch.name', 'العليا');

    $foreign = Invoice::factory()->create(['number' => 'INV-FOREIGN']);

    $this->getJson('/api/v1/subscriber/invoices/'.$foreign->id)->assertNotFound();
});

it('restricts invoices to default branch when user is not all_branches', function () {
    $ctx = invoiceContext();
    $ctx['user']->forceFill(['all_branches' => false])->save();

    Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'number' => 'INV-B1-ONLY',
        'cashier_id' => $ctx['user']->id,
    ]);
    Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['otherBranch']->id,
        'number' => 'INV-B2-HIDDEN',
        'cashier_id' => $ctx['user']->id,
    ]);

    $this->getJson('/api/v1/subscriber/invoices')
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.number', 'INV-B1-ONLY');
});
