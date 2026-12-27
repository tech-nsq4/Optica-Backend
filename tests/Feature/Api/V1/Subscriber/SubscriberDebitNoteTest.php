<?php

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('issues a debit note that increases the amount owed', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    Sanctum::actingAs($user, ['subscriber']);

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'type' => InvoiceType::Sale,
        'number' => 'INV-B1-000100',
        'gross' => 10000,
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
        'paid' => 11500,
        'payment_status' => InvoicePaymentStatus::Paid,
    ]);

    $line = InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'name' => 'Service undercharge',
        'qty' => 1,
        'unit_price' => 10000,
        'taxable' => 10000,
        'vat_category' => VatCategory::Standard,
        'vat_rate' => 15,
        'vat' => 1500,
        'total' => 11500,
    ]);

    $this->postJson('/api/v1/subscriber/invoices/'.$invoice->id.'/debit-notes', [
        'lines' => [
            ['invoice_line_id' => $line->id, 'qty' => 1],
        ],
        'reason' => 'order_error',
        'note' => 'فرق سعر منسي',
    ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.type', 'debit')
        ->assertJsonPath('data.invoice.total', 11500)
        ->assertJsonPath('data.invoice.payment_status', 'unpaid')
        ->assertJsonPath('data.invoice.number', 'DN-B1-000001');
});
