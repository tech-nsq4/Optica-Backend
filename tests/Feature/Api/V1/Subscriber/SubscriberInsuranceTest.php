<?php

use App\Contracts\Insurance\InsuranceGateway;
use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\ClaimType;
use App\Enums\Subscriber\CustomerIdentityType;
use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Models\Shared\Insurer;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\CustomerInsurance;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Insurance\FakeInsuranceGateway;
use App\Services\Subscriber\CategoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, customer: Customer, insurer: Insurer, product: Product}
 */
function insuranceContext(): array
{
    $subscriber = Subscriber::factory()->active()->create([
        'vat_number' => '300000000000003',
    ]);
    app(CategoryService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'provider_id' => '7055450808',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    $insurer = Insurer::factory()->create([
        'name' => 'Bupa Arabia',
        'nphies_payer_id' => 'INS-BUPA',
        'payer_license' => 'PAYER-BUPA',
        'is_active' => true,
    ]);

    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
        'national_id' => '1098765432',
        'identity_type' => CustomerIdentityType::NationalId,
        'last_branch_id' => $branch->id,
    ]);

    CustomerInsurance::factory()->create([
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'policy_no' => 'BUP-778120',
        'optical_cap' => 100000,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $frameId = (int) $subscriber->categories()->where('slug', 'frame')->value('id');
    $create = test()->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'كلوب ماستر',
        'brand_name' => 'Ray-Ban',
        'sku' => 'FR-RB5154',
        'price' => 69000,
        'cost' => 38000,
        'opening_stock' => [
            ['branch_id' => $branch->id, 'qty' => 5],
        ],
    ])->assertCreated();

    $product = Product::query()->findOrFail($create->json('data.product.id'));

    return compact('user', 'branch', 'customer', 'insurer', 'product');
}

it('binds the fake insurance gateway by default in tests', function () {
    expect(app(InsuranceGateway::class))->toBeInstanceOf(FakeInsuranceGateway::class);
});

it('checks customer eligibility through the fake gateway', function () {
    ['customer' => $customer, 'branch' => $branch] = insuranceContext();

    $this->postJson('/api/v1/subscriber/insurance/eligibility', [
        'customer_id' => $customer->id,
        'branch_id' => $branch->id,
    ])
        ->assertOk()
        ->assertJsonPath('data.eligibility.status', 'eligible')
        ->assertJsonPath('data.claim.type', 'eligibility')
        ->assertJsonPath('data.eligibility.policies.0.reference', 'POL-FAKE-001');

    expect(Claim::query()->where('type', ClaimType::Eligibility)->count())->toBe(1);
});

it('creates a draft claim when a sale includes insurance share', function () {
    ['branch' => $branch, 'customer' => $customer, 'product' => $product, 'insurer' => $insurer] = insuranceContext();

    $response = $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'lines' => [
            ['product_id' => $product->id, 'qty' => 1],
        ],
        'discount' => 0,
        'insurance_share' => 20000,
        'payments' => [
            ['method' => 'cash', 'amount' => 59350, 'meta' => ['tendered' => 60000]],
        ],
    ])->assertCreated();

    $invoiceId = $response->json('data.invoice.id');

    $claim = Claim::query()->where('invoice_id', $invoiceId)->where('type', ClaimType::Claim)->first();
    expect($claim)->not->toBeNull()
        ->and($claim->status)->toBe(ClaimStatus::Draft)
        ->and((int) $claim->amount)->toBe(20000)
        ->and((int) $claim->insurer_id)->toBe($insurer->id);

    $this->getJson('/api/v1/subscriber/insurance/claims')
        ->assertOk()
        ->assertJsonPath('data.claims.0.number', $claim->number)
        ->assertJsonPath('data.claims.0.status', 'draft');
});

it('submits a draft claim and records gateway approval', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'total' => 79350,
        'insurance_share' => 20000,
        'paid' => 59350,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $user->id,
    ]);

    $claim = Claim::factory()->create([
        'uuid' => (string) Str::uuid(),
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'invoice_id' => $invoice->id,
        'number' => 'CLM-1001',
        'type' => ClaimType::Claim,
        'status' => ClaimStatus::Draft,
        'amount' => 20000,
        'created_by' => $user->id,
    ]);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$claim->id.'/submit')
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'approved')
        ->assertJsonPath('data.claim.approved_amount', 20000)
        ->assertJsonPath('data.claim.gateway_ref', fn ($v) => is_string($v) && str_starts_with($v, 'FAKE-'));
});

it('processes a signed insurance webhook for pending claims', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();

    $uuid = (string) Str::uuid();
    $claim = Claim::factory()->create([
        'uuid' => $uuid,
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'number' => 'CLM-1002',
        'type' => ClaimType::Claim,
        'status' => ClaimStatus::Submitted,
        'amount' => 15000,
        'created_by' => $user->id,
    ]);

    $body = json_encode([
        'request_id' => $uuid,
        'status' => 'approved',
        'reference' => 'NPH-99881',
        'approved_amount' => 15000,
    ], JSON_THROW_ON_ERROR);

    $signature = hash_hmac('sha256', $body, (string) config('insurance.webhook_secret'));

    $this->call(
        'POST',
        '/api/v1/webhooks/insurance',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_INSURANCE_SIGNATURE' => $signature,
        ],
        $body,
    )
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'approved')
        ->assertJsonPath('data.claim.gateway_ref', 'NPH-99881');

    expect($claim->fresh()->status)->toBe(ClaimStatus::Approved);
});

it('records insurer payment and writes rejected claims off to the customer', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'total' => 79350,
        'insurance_share' => 20000,
        'paid' => 59350,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $user->id,
    ]);

    Payment::query()->create([
        'subscriber_id' => $user->subscriber_id,
        'invoice_id' => $invoice->id,
        'method' => PaymentMethod::Insurance,
        'amount' => 20000,
        'status' => PaymentStatus::Pending,
        'user_id' => $user->id,
    ]);

    $approved = Claim::factory()->create([
        'uuid' => (string) Str::uuid(),
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'invoice_id' => $invoice->id,
        'number' => 'CLM-2001',
        'type' => ClaimType::Claim,
        'status' => ClaimStatus::Approved,
        'amount' => 20000,
        'approved_amount' => 20000,
        'created_by' => $user->id,
    ]);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$approved->id.'/payment', [
        'amount' => 20000,
        'reference' => 'BUPA-PAY-1',
    ])
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'paid');

    expect(Payment::query()->where('invoice_id', $invoice->id)->where('method', PaymentMethod::Insurance)->first()?->status)
        ->toBe(PaymentStatus::Captured);

    $rejectedInvoice = Invoice::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'total' => 50000,
        'insurance_share' => 15000,
        'paid' => 35000,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $user->id,
    ]);

    Payment::query()->create([
        'subscriber_id' => $user->subscriber_id,
        'invoice_id' => $rejectedInvoice->id,
        'method' => PaymentMethod::Insurance,
        'amount' => 15000,
        'status' => PaymentStatus::Pending,
        'user_id' => $user->id,
    ]);

    $rejected = Claim::factory()->create([
        'uuid' => (string) Str::uuid(),
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'invoice_id' => $rejectedInvoice->id,
        'number' => 'CLM-2002',
        'type' => ClaimType::Claim,
        'status' => ClaimStatus::Rejected,
        'amount' => 15000,
        'approved_amount' => 0,
        'rejection_reason' => 'Policy expired',
        'created_by' => $user->id,
    ]);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$rejected->id.'/write-off')
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'rejected');

    expect((int) $rejectedInvoice->fresh()->insurance_share)->toBe(0)
        ->and(Payment::query()->where('invoice_id', $rejectedInvoice->id)->where('method', PaymentMethod::Insurance)->exists())->toBeFalse();
});

it('ages what each insurer still owes per invoice and follows collection and partial write-off', function () {
    $this->travelTo(Carbon::parse('2026-06-15 09:00:00', 'Asia/Riyadh'));
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $bupa] = insuranceContext();
    $bupa->forceFill(['name_ar' => 'بوبا'])->save();
    $tawuniya = Insurer::factory()->create(['name' => 'Tawuniya', 'name_ar' => 'التعاونية', 'is_active' => true]);

    $pendingInvoice = function (string $issuedAt, int $share, ClaimStatus $status, Insurer $insurer, ?int $approved = null, PaymentStatus $paymentStatus = PaymentStatus::Pending) use ($user, $branch, $customer): array {
        $invoice = Invoice::factory()->create([
            'subscriber_id' => $user->subscriber_id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'total' => $share + 10000,
            'insurance_share' => $share,
            'paid' => 10000,
            'payment_status' => InvoicePaymentStatus::Partial,
            'cashier_id' => $user->id,
            'issued_at' => Carbon::parse($issuedAt, 'Asia/Riyadh')->utc(),
        ]);
        Payment::query()->create([
            'subscriber_id' => $user->subscriber_id,
            'invoice_id' => $invoice->id,
            'method' => PaymentMethod::Insurance,
            'amount' => $share,
            'status' => $paymentStatus,
            'user_id' => $user->id,
        ]);
        $claim = Claim::factory()->create([
            'uuid' => (string) Str::uuid(),
            'subscriber_id' => $user->subscriber_id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'insurer_id' => $insurer->id,
            'invoice_id' => $invoice->id,
            'number' => 'CLM-'.$invoice->id,
            'type' => ClaimType::Claim,
            'status' => $status,
            'amount' => $share,
            'approved_amount' => $approved,
            'created_by' => $user->id,
        ]);

        return ['invoice' => $invoice, 'claim' => $claim];
    };

    $recent = $pendingInvoice('2026-06-01 20:00:00', 20000, ClaimStatus::Approved, $bupa, 20000);
    $partial = $pendingInvoice('2026-04-01 01:30:00', 15000, ClaimStatus::PartiallyApproved, $bupa, 10000);
    $old = $pendingInvoice('2026-01-10 12:00:00', 30000, ClaimStatus::Draft, $tawuniya);
    $pendingInvoice('2026-02-01 12:00:00', 9000, ClaimStatus::Paid, $tawuniya, 9000, PaymentStatus::Captured);

    $this->getJson('/api/v1/subscriber/insurance/receivables')
        ->assertOk()
        ->assertJsonPath('data.as_of', '2026-06-15')
        ->assertJsonPath('data.totals.invoices', 3)
        ->assertJsonPath('data.totals.amount', 65000)
        ->assertJsonPath('data.totals.buckets', ['0_30' => 20000, '31_60' => 0, '61_90' => 15000, '91_120' => 0, 'over_120' => 30000])
        ->assertJsonPath('data.insurers.0.name', 'بوبا')
        ->assertJsonPath('data.insurers.0.amount', 35000)
        ->assertJsonPath('data.insurers.0.oldest_days', 75)
        ->assertJsonPath('data.insurers.1.name', 'التعاونية')
        ->assertJsonPath('data.insurers.1.buckets.over_120', 30000)
        ->assertJsonPath('data.invoices.0.invoice_id', $old['invoice']->id)
        ->assertJsonPath('data.invoices.0.age_days', 156)
        ->assertJsonPath('data.invoices.0.claim.can_collect', false)
        ->assertJsonPath('data.invoices.1.invoice_id', $partial['invoice']->id)
        ->assertJsonPath('data.invoices.1.issued_on', '2026-04-01')
        ->assertJsonPath('data.invoices.1.claim.can_write_off', true)
        ->assertJsonPath('data.invoices.2.issued_on', '2026-06-01')
        ->assertJsonPath('data.invoices.2.age_days', 14)
        ->assertJsonPath('data.invoices.2.claim.can_collect', true)
        ->assertJsonPath('data.invoices.2.claim.can_write_off', false);

    $this->getJson('/api/v1/subscriber/insurance/receivables?insurer_id='.$tawuniya->id)
        ->assertOk()
        ->assertJsonPath('data.totals.amount', 30000)
        ->assertJsonCount(1, 'data.invoices');

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$partial['claim']->id.'/write-off')
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'partially_approved');

    expect((int) $partial['invoice']->fresh()->insurance_share)->toBe(10000);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$partial['claim']->id.'/write-off')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['claim' => 'Nothing is left to write off on this claim.']);

    $this->getJson('/api/v1/subscriber/insurance/receivables')
        ->assertOk()
        ->assertJsonPath('data.totals.amount', 60000)
        ->assertJsonPath('data.invoices.1.amount', 10000)
        ->assertJsonPath('data.invoices.1.claim.can_write_off', false);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$partial['claim']->id.'/payment', ['amount' => 10000, 'reference' => 'BUPA-77'])
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'paid');

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$recent['claim']->id.'/payment', ['amount' => 20000])
        ->assertOk();

    $this->getJson('/api/v1/subscriber/insurance/receivables')
        ->assertOk()
        ->assertJsonPath('data.totals.amount', 30000)
        ->assertJsonCount(1, 'data.insurers')
        ->assertJsonPath('data.insurers.0.name', 'التعاونية');
});

it('hides claims from other shops', function () {
    ['user' => $user] = insuranceContext();
    $foreign = Claim::factory()->create(['number' => 'CLM-FOREIGN']);

    $this->getJson('/api/v1/subscriber/insurance/claims')
        ->assertOk()
        ->assertJsonMissing(['number' => 'CLM-FOREIGN']);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$foreign->id.'/submit')
        ->assertNotFound();

    expect((int) $user->subscriber_id)->not->toBe((int) $foreign->subscriber_id);
});
