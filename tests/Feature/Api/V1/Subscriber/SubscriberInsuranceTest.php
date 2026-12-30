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
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Insurance\FakeInsuranceGateway;
use App\Services\Insurance\HttpInsuranceGateway;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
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

/**
 * @param  array{user: User, branch: Branch, customer: Customer, insurer: Insurer, product: Product}  $context
 * @param  array<string, mixed>  $attributes
 */
function priorApproval(array $context, array $attributes = []): Claim
{
    $shared = [
        'subscriber_id' => $context['user']->subscriber_id,
        'branch_id' => $context['branch']->id,
        'customer_id' => $context['customer']->id,
    ];

    return Claim::factory()->create([
        ...$shared,
        'insurer_id' => $context['insurer']->id,
        'prescription_id' => $attributes['prescription_id'] ?? Prescription::factory()->create($shared)->id,
        'type' => ClaimType::Preauthorization,
        'status' => ClaimStatus::Approved,
        'amount' => 20000,
        'approved_amount' => 20000,
        'gateway_ref' => 'PA-1',
        ...$attributes,
    ]);
}

/**
 * @param  array{user: User, branch: Branch, customer: Customer, insurer: Insurer, product: Product}  $context
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function insuredSale(array $context, ?Claim $preauth, array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $context['branch']->id,
        'customer_id' => $context['customer']->id,
        'prescription_id' => $preauth?->prescription_id,
        'preauth_id' => $preauth?->id,
        'lines' => [
            ['product_id' => $context['product']->id, 'qty' => 1],
        ],
        'discount' => 0,
        'insurance_share' => 20000,
        'payments' => [
            ['method' => 'cash', 'amount' => 59350, 'meta' => ['tendered' => 60000]],
        ],
        ...$overrides,
    ];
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
    $context = insuranceContext();
    $insurer = $context['insurer'];
    $preauth = priorApproval($context);

    $response = $this->postJson('/api/v1/subscriber/sales', insuredSale($context, $preauth))->assertCreated();

    $invoiceId = $response->json('data.invoice.id');

    $claim = Claim::query()->where('invoice_id', $invoiceId)->where('type', ClaimType::Claim)->first();
    expect($claim)->not->toBeNull()
        ->and($claim->status)->toBe(ClaimStatus::Draft)
        ->and((int) $claim->amount)->toBe(20000)
        ->and((int) $claim->insurer_id)->toBe($insurer->id)
        ->and((int) $claim->preauth_id)->toBe($preauth->id)
        ->and((int) $claim->prescription_id)->toBe((int) $preauth->prescription_id);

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

it('reports receivables, drafts, payment speed and rejection rate independently of the listed claims', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();
    $url = '/api/v1/subscriber/insurance/claims';

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.stats.outstanding_amount', 0)
        ->assertJsonPath('data.stats.avg_payment_days', null)
        ->assertJsonPath('data.stats.rejected_pct', null);

    $claim = fn (array $attributes): Claim => Claim::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        ...$attributes,
    ]);

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'total' => 79350,
        'insurance_share' => 20000,
        'cashier_id' => $user->id,
    ]);
    Payment::query()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'invoice_id' => $invoice->id,
        'method' => PaymentMethod::Insurance,
        'amount' => 20000,
        'status' => PaymentStatus::Pending,
    ]);
    $claim(['invoice_id' => $invoice->id, 'status' => ClaimStatus::Submitted, 'amount' => 20000, 'submitted_at' => now()->subDays(3)]);

    $claim(['status' => ClaimStatus::Paid, 'submitted_at' => now()->subDays(30), 'decided_at' => now()->subDays(28), 'paid_at' => now()->subDays(20)]);
    $claim(['status' => ClaimStatus::Paid, 'submitted_at' => now()->subDays(25), 'paid_at' => now()->subDays(5)]);
    $claim(['status' => ClaimStatus::Rejected, 'submitted_at' => now()->subDays(10), 'decided_at' => now()->subDays(9)]);
    $claim(['status' => ClaimStatus::Approved, 'submitted_at' => now()->subDays(10), 'decided_at' => now()->subDays(9)]);
    $claim(['status' => ClaimStatus::Paid, 'submitted_at' => now()->subDays(300), 'decided_at' => now()->subDays(299), 'paid_at' => now()->subDays(120)]);
    $claim(['status' => ClaimStatus::Rejected, 'submitted_at' => now()->subDays(150), 'decided_at' => now()->subDays(149)]);
    $claim(['status' => ClaimStatus::Draft]);
    $otherInsurer = Insurer::factory()->create();
    $claim(['status' => ClaimStatus::Draft, 'insurer_id' => $otherInsurer->id]);
    Claim::factory()->create(['status' => ClaimStatus::Rejected, 'decided_at' => now()]);

    foreach ([$url, $url.'?status=paid'] as $listUrl) {
        $this->getJson($listUrl)
            ->assertOk()
            ->assertJsonPath('data.stats.outstanding_amount', 20000)
            ->assertJsonPath('data.stats.outstanding_invoices', 1)
            ->assertJsonPath('data.stats.draft_count', 2)
            ->assertJsonPath('data.stats.avg_payment_days', 15)
            ->assertJsonPath('data.stats.rejected_pct', 25)
            ->assertJsonPath('data.stats.window_days', 90);
    }

    $this->getJson($url.'?insurer='.$otherInsurer->id)
        ->assertOk()
        ->assertJsonPath('data.stats.outstanding_amount', 0)
        ->assertJsonPath('data.stats.draft_count', 2)
        ->assertJsonPath('data.stats.avg_payment_days', null);
});

it('limits branch users to the claims of their branch in every action', function () {
    ['user' => $owner, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();
    $url = '/api/v1/subscriber/insurance/claims';
    $otherBranch = Branch::factory()->create(['subscriber_id' => $owner->subscriber_id, 'code' => 'B2']);
    $claim = fn (Branch $claimBranch, ClaimStatus $status): Claim => Claim::factory()->create([
        'subscriber_id' => $owner->subscriber_id,
        'branch_id' => $claimBranch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'status' => $status,
    ]);
    $ownDraft = $claim($branch, ClaimStatus::Draft);
    $otherDraft = $claim($otherBranch, ClaimStatus::Draft);
    $otherApproved = $claim($otherBranch, ClaimStatus::Approved);
    $otherRejected = $claim($otherBranch, ClaimStatus::Rejected);

    Sanctum::actingAs(User::factory()->forSubscriber($owner->subscriber)->create([
        'all_branches' => false,
        'default_branch_id' => $branch->id,
    ]), ['subscriber']);

    $this->getJson($url)
        ->assertOk()
        ->assertJsonCount(1, 'data.claims')
        ->assertJsonPath('data.claims.0.id', $ownDraft->id)
        ->assertJsonPath('data.status_counts.draft', 1)
        ->assertJsonPath('data.status_counts.approved', 0);
    $this->postJson($url.'/'.$otherDraft->id.'/submit')->assertNotFound();
    $this->postJson($url.'/'.$otherApproved->id.'/payment', ['amount' => 100])->assertNotFound();
    $this->postJson($url.'/'.$otherRejected->id.'/write-off')->assertNotFound();
    $this->postJson('/api/v1/subscriber/insurance/eligibility', ['customer_id' => $customer->id, 'branch_id' => $otherBranch->id])->assertForbidden();
    $this->postJson($url.'/submit-drafts')->assertOk()->assertJsonPath('data.submitted', 1);

    expect($ownDraft->fresh()->status)->not->toBe(ClaimStatus::Draft)
        ->and($otherDraft->fresh()->status)->toBe(ClaimStatus::Draft)
        ->and($otherApproved->fresh()->status)->toBe(ClaimStatus::Approved)
        ->and($otherRejected->fresh()->status)->toBe(ClaimStatus::Rejected);
});

it('keeps submitting drafts after one fails and reports the reason', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();
    $drafts = Claim::factory()->count(3)->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'status' => ClaimStatus::Draft,
    ]);
    config(['insurance.gateway_url' => 'https://gateway.test']);
    app()->instance(InsuranceGateway::class, app(HttpInsuranceGateway::class));
    Http::fake(['gateway.test/*' => Http::sequence()
        ->push(['status' => 'pending'])
        ->push([], 500)
        ->push(['status' => 'pending'])]);

    $this->postJson('/api/v1/subscriber/insurance/claims/submit-drafts')
        ->assertOk()
        ->assertJsonPath('data.submitted', 2)
        ->assertJsonPath('data.failed', 1)
        ->assertJsonPath('data.failures.0.id', $drafts[1]->id)
        ->assertJsonPath('data.failures.0.number', $drafts[1]->number)
        ->assertJsonPath('data.failures.0.code', 'gateway_error');

    expect($drafts->map(fn (Claim $claim): ClaimStatus => $claim->fresh()->status)->all())
        ->toBe([ClaimStatus::Submitted, ClaimStatus::Draft, ClaimStatus::Submitted]);
});

it('tries an unreachable gateway once and leaves every draft for later', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();
    Claim::factory()->count(3)->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'status' => ClaimStatus::Draft,
    ]);
    config(['insurance.gateway_url' => 'https://gateway.test']);
    app()->instance(InsuranceGateway::class, app(HttpInsuranceGateway::class));
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    });

    $this->postJson('/api/v1/subscriber/insurance/claims/submit-drafts')
        ->assertOk()
        ->assertJsonPath('data.submitted', 0)
        ->assertJsonPath('data.failed', 3)
        ->assertJsonPath('data.failures.2.code', 'gateway_unreachable');

    expect($attempts)->toBe(1)
        ->and(Claim::query()->where('status', ClaimStatus::Draft)->count())->toBe(3);
});

it('searches and counts claims across every page', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();
    $url = '/api/v1/subscriber/insurance/claims';
    $attributes = [
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
    ];
    $invoice = Invoice::factory()->create(['subscriber_id' => $user->subscriber_id, 'branch_id' => $branch->id, 'number' => 'INV-OLD-77']);
    $oldest = Claim::factory()->create([...$attributes, 'number' => 'CLM-OLDEST', 'invoice_id' => $invoice->id, 'status' => ClaimStatus::PartiallyApproved]);
    Claim::factory()->create([...$attributes, 'status' => ClaimStatus::Approved]);
    foreach (range(1, 20) as $ignored) {
        Claim::factory()->create([...$attributes, 'status' => ClaimStatus::Rejected]);
    }

    $this->getJson($url.'?page=2')
        ->assertOk()
        ->assertJsonPath('meta.total', 22)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('data.claims.1.id', $oldest->id)
        ->assertJsonPath('data.status_counts.rejected', 20)
        ->assertJsonPath('data.status_counts.partially_approved', 1);

    $this->getJson($url.'?statuses[]=approved&statuses[]=partially_approved')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.status_counts.rejected', 20);

    foreach (['OLDEST', 'OLD-77'] as $search) {
        $this->getJson($url.'?q='.$search)
            ->assertOk()
            ->assertJsonCount(1, 'data.claims')
            ->assertJsonPath('data.claims.0.id', $oldest->id)
            ->assertJsonPath('data.status_counts.rejected', 0);
    }

    $this->getJson($url.'?q='.urlencode($customer->name))->assertOk()->assertJsonPath('meta.total', 22);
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

it('requests a prior approval from an exam and sends it to the insurer', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer, 'insurer' => $insurer] = insuranceContext();
    $url = '/api/v1/subscriber/insurance/preauthorizations';
    $shared = ['subscriber_id' => $user->subscriber_id, 'branch_id' => $branch->id, 'customer_id' => $customer->id];
    $exam = Prescription::factory()->create($shared);
    $draftExam = Prescription::factory()->draft()->create($shared);
    $foreignExam = Prescription::factory()->create();

    $this->postJson($url, ['prescription_id' => $draftExam->id, 'amount' => 20000])->assertUnprocessable()->assertJsonValidationErrors('prescription_id');
    $this->postJson($url, ['prescription_id' => $foreignExam->id, 'amount' => 20000])->assertUnprocessable()->assertJsonValidationErrors('prescription_id');
    $this->postJson($url, ['prescription_id' => $exam->id, 'amount' => 100001])->assertUnprocessable()->assertJsonValidationErrors('amount');

    $claimId = $this->postJson($url, ['prescription_id' => $exam->id, 'amount' => 20000])
        ->assertCreated()
        ->assertJsonPath('data.claim.type', 'preauthorization')
        ->assertJsonPath('data.claim.status', 'draft')
        ->assertJsonPath('data.claim.prescription_id', $exam->id)
        ->json('data.claim.id');

    expect((int) Claim::query()->findOrFail($claimId)->insurer_id)->toBe($insurer->id);

    $this->postJson($url, ['prescription_id' => $exam->id, 'amount' => 5000])->assertUnprocessable()->assertJsonValidationErrors('prescription_id');
    $this->getJson($url.'?usable=1&customer_id='.$customer->id)->assertOk()->assertJsonCount(0, 'data.preauthorizations');

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$claimId.'/submit')
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'approved')
        ->assertJsonPath('data.claim.approved_amount', 20000);

    $this->getJson($url.'?usable=1&customer_id='.$customer->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.preauthorizations')
        ->assertJsonPath('data.preauthorizations.0.id', $claimId);
});

it('refuses a prior approval request without valid insurance', function () {
    ['user' => $user, 'branch' => $branch, 'customer' => $customer] = insuranceContext();
    $exam = Prescription::factory()->create(['subscriber_id' => $user->subscriber_id, 'branch_id' => $branch->id, 'customer_id' => $customer->id]);
    CustomerInsurance::query()->where('customer_id', $customer->id)->delete();

    $this->postJson('/api/v1/subscriber/insurance/preauthorizations', ['prescription_id' => $exam->id, 'amount' => 20000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['prescription_id' => 'Customer does not have a valid insurance policy.']);
});

it('lets the optometrist request a prior approval but not answer it', function () {
    $context = insuranceContext();
    $exam = Prescription::factory()->create([
        'subscriber_id' => $context['user']->subscriber_id,
        'branch_id' => $context['branch']->id,
        'customer_id' => $context['customer']->id,
    ]);
    $url = '/api/v1/subscriber/insurance/preauthorizations';
    app(RoleService::class)->ensureDefaults($context['user']->subscriber);
    $employee = fn (string $role): User => User::factory()->forSubscriber($context['user']->subscriber)->create([
        'role_id' => Role::query()->where('subscriber_id', $context['user']->subscriber_id)->where('key', $role)->value('id'),
        'all_branches' => false,
        'default_branch_id' => $context['branch']->id,
    ]);

    Sanctum::actingAs($employee('cashier'), ['subscriber']);
    $this->postJson($url, ['prescription_id' => $exam->id, 'amount' => 20000])->assertForbidden();

    Sanctum::actingAs($employee('optometrist'), ['subscriber']);
    $claimId = $this->postJson($url, ['prescription_id' => $exam->id, 'amount' => 20000])->assertCreated()->json('data.claim.id');
    $this->postJson("{$url}/{$claimId}/response", ['decision' => 'approved', 'approved_amount' => 20000, 'reference' => 'PA-9'])->assertForbidden();
    $this->postJson("/api/v1/subscriber/insurance/claims/{$claimId}/submit")->assertForbidden();
});

it('records the insurer answer by hand once', function () {
    $context = insuranceContext();
    $url = fn (Claim $claim): string => '/api/v1/subscriber/insurance/preauthorizations/'.$claim->id.'/response';
    $pending = priorApproval($context, ['status' => ClaimStatus::Submitted, 'approved_amount' => null, 'gateway_ref' => 'GW-1']);

    $this->postJson($url($pending), ['decision' => 'approved'])->assertUnprocessable()->assertJsonValidationErrors(['approved_amount', 'reference']);
    $this->postJson($url($pending), ['decision' => 'approved', 'approved_amount' => 20001, 'reference' => 'PA-7'])->assertUnprocessable()->assertJsonValidationErrors('approved_amount');
    $this->postJson($url($pending), ['decision' => 'approved', 'approved_amount' => 15000, 'reference' => 'PA-7'])
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'partially_approved')
        ->assertJsonPath('data.claim.approved_amount', 15000)
        ->assertJsonPath('data.claim.gateway_ref', 'PA-7');
    $this->postJson($url($pending), ['decision' => 'rejected', 'note' => 'changed'])->assertUnprocessable()->assertJsonValidationErrors('claim');

    $draft = priorApproval($context, ['status' => ClaimStatus::Draft, 'approved_amount' => null]);
    $this->postJson($url($draft), ['decision' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('note');
    $this->postJson($url($draft), ['decision' => 'rejected', 'note' => 'Not covered'])
        ->assertOk()
        ->assertJsonPath('data.claim.status', 'rejected')
        ->assertJsonPath('data.claim.rejection_reason', 'Not covered');

    $invoiceClaim = priorApproval($context, ['type' => ClaimType::Claim, 'status' => ClaimStatus::Submitted]);
    $this->postJson($url($invoiceClaim), ['decision' => 'rejected', 'note' => 'x'])->assertNotFound();
});

it('refuses an insured sale without a suitable prior approval', function (Closure $build, string $field) {
    $context = insuranceContext();
    [$preauth, $overrides] = $build($context);

    $this->postJson('/api/v1/subscriber/sales', insuredSale($context, $preauth, $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Invoice::query()->count())->toBe(0);
})->with([
    'missing' => [fn (array $context): array => [null, []], 'preauth_id'],
    'still pending' => [fn (array $context): array => [priorApproval($context, ['status' => ClaimStatus::Submitted]), []], 'preauth_id'],
    'rejected' => [fn (array $context): array => [priorApproval($context, ['status' => ClaimStatus::Rejected]), []], 'preauth_id'],
    'an ordinary claim' => [fn (array $context): array => [priorApproval($context, ['type' => ClaimType::Claim]), []], 'preauth_id'],
    'another insurer' => [fn (array $context): array => [priorApproval($context, ['insurer_id' => Insurer::factory()->create()->id]), []], 'preauth_id'],
    'another customer' => [fn (array $context): array => [priorApproval($context, ['customer_id' => Customer::factory()->create(['subscriber_id' => $context['user']->subscriber_id])->id]), []], 'preauth_id'],
    'another branch' => [fn (array $context): array => [priorApproval($context, ['branch_id' => Branch::factory()->create(['subscriber_id' => $context['user']->subscriber_id])->id]), []], 'preauth_id'],
    'another exam' => [fn (array $context): array => [priorApproval($context), ['prescription_id' => priorApproval($context)->prescription_id]], 'preauth_id'],
    'no exam' => [fn (array $context): array => [priorApproval($context), ['prescription_id' => null]], 'preauth_id'],
    'less than the share' => [fn (array $context): array => [priorApproval($context, ['approved_amount' => 19999]), []], 'insurance_share'],
]);

it('uses each prior approval for one invoice only', function () {
    $context = insuranceContext();
    $preauth = priorApproval($context);
    $list = '/api/v1/subscriber/insurance/preauthorizations?prescription_id='.$preauth->prescription_id;

    $number = $this->postJson('/api/v1/subscriber/sales', insuredSale($context, $preauth))->assertCreated()->json('data.invoice.number');
    $this->postJson('/api/v1/subscriber/sales', insuredSale($context, $preauth))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['preauth_id' => 'The prior approval has already been used.']);

    $this->getJson($list)->assertOk()->assertJsonPath('data.preauthorizations.0.used_by_invoice.number', $number);
    $this->getJson($list.'&usable=1')->assertOk()->assertJsonCount(0, 'data.preauthorizations');
});

it('sends the prior approval reference with the invoice claim', function () {
    $context = insuranceContext();
    $preauth = priorApproval($context);
    $this->postJson('/api/v1/subscriber/sales', insuredSale($context, $preauth))->assertCreated();
    $claim = Claim::query()->where('preauth_id', $preauth->id)->firstOrFail();
    config(['insurance.gateway_url' => 'https://gateway.test']);
    app()->instance(InsuranceGateway::class, app(HttpInsuranceGateway::class));
    Http::fake(['gateway.test/*' => Http::response(['status' => 'pending'])]);

    $this->postJson('/api/v1/subscriber/insurance/claims/'.$claim->id.'/submit')->assertOk();

    Http::assertSent(fn ($request): bool => $request['preauthorization'] === [
        'id' => $preauth->uuid,
        'reference' => 'PA-1',
        'approvedAmount' => 20000,
    ]);
});

it('never collects or writes off a record that is not an invoice claim', function (ClaimType $type) {
    $context = insuranceContext();
    $approved = priorApproval($context, ['type' => $type]);
    $rejected = priorApproval($context, ['type' => $type, 'status' => ClaimStatus::Rejected]);
    $url = '/api/v1/subscriber/insurance/claims/';

    $this->postJson($url.$approved->id.'/payment', ['amount' => 20000])->assertUnprocessable()->assertJsonValidationErrors('claim');
    $this->postJson($url.$rejected->id.'/write-off')->assertUnprocessable()->assertJsonValidationErrors('claim');

    expect($approved->fresh()->status)->toBe(ClaimStatus::Approved);
})->with([ClaimType::Preauthorization, ClaimType::Eligibility]);

it('keeps a decided prior approval when a late webhook arrives', function () {
    $preauth = priorApproval(insuranceContext());
    $body = json_encode(['request_id' => $preauth->uuid, 'status' => 'rejected'], JSON_THROW_ON_ERROR);

    $this->call('POST', '/api/v1/webhooks/insurance', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_INSURANCE_SIGNATURE' => hash_hmac('sha256', $body, (string) config('insurance.webhook_secret')),
    ], $body)->assertOk();

    expect($preauth->fresh()->status)->toBe(ClaimStatus::Approved);
});
