<?php

use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('downloads a binary invoice pdf', function () {
    $subscriber = Subscriber::factory()->active()->create(['name' => 'بصريات النور']);
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'name' => 'الفرع الرئيسي']);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create(['name' => 'أحمد']);

    Sanctum::actingAs($user, ['subscriber']);

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'number' => 'INV-B1-000001',
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
        'paid' => 11500,
    ]);

    InvoiceLine::factory()->create([
        'invoice_id' => $invoice->id,
        'name' => 'إطار',
        'qty' => 1,
        'unit_price' => 10000,
        'taxable' => 10000,
        'vat' => 1500,
        'total' => 11500,
    ]);

    $response = $this->get('/api/v1/subscriber/invoices/'.$invoice->id.'/print');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('downloads a binary prescription pdf', function () {
    $subscriber = Subscriber::factory()->active()->create(['name' => 'بصريات النور']);
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create(['name' => 'نورة']);

    Sanctum::actingAs($user, ['subscriber']);

    $prescription = Prescription::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'examiner_id' => $user->id,
        'type' => PrescriptionType::Distance,
        'status' => PrescriptionStatus::Final,
        'od_sph' => -1.25,
        'os_sph' => -1.50,
        'examined_at' => now(),
    ]);

    $response = $this->get('/api/v1/subscriber/prescriptions/'.$prescription->id.'/print');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});
