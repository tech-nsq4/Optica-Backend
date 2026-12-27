<?php

use App\Enums\Subscriber\ExamFollowUpCloseReason;
use App\Enums\Subscriber\ExamFollowUpStatus;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\ExamFollowUp;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\SaleHold;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, customer: Customer, examiner: User}
 */
function followUpContext(): array
{
    $subscriber = Subscriber::factory()->active()->create([
        'name' => 'Noor Vision',
        'vat_number' => '300000000000003',
    ]);
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'name' => 'عبدالرحمن السالم',
    ]);
    $examiner = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'د. ليان المالكي',
        'title' => 'أخصائية بصريات',
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'customer', 'examiner');
}

it('creates an open follow-up when a final prescription needs glasses', function () {
    $ctx = followUpContext();

    $response = $this->postJson('/api/v1/subscriber/prescriptions', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => PrescriptionType::Distance->value,
        'status' => PrescriptionStatus::Final->value,
        'od_sph' => -2.25,
        'od_cyl' => -0.75,
        'od_axis' => 180,
        'os_sph' => -2.00,
        'pd_far' => 63,
    ])->assertCreated();

    $prescriptionId = (int) $response->json('data.prescription.id');

    expect(ExamFollowUp::query()->where('prescription_id', $prescriptionId)->exists())->toBeTrue()
        ->and($response->json('data.prescription.needs_glasses'))->toBeTrue();

    $this->getJson('/api/v1/subscriber/follow-ups?status=open')
        ->assertOk()
        ->assertJsonPath('data.kpis.open', 1)
        ->assertJsonPath('data.follow_ups.0.customer.name', 'سارة العتيبي')
        ->assertJsonPath('data.follow_ups.0.prescription.id', $prescriptionId);
});

it('skips follow-up when needs_glasses is false', function () {
    $ctx = followUpContext();

    $this->postJson('/api/v1/subscriber/prescriptions', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => PrescriptionType::Distance->value,
        'status' => PrescriptionStatus::Final->value,
        'needs_glasses' => false,
        'od_sph' => -1.00,
        'pd_far' => 62,
    ])->assertCreated();

    expect(ExamFollowUp::query()->count())->toBe(0);

    $this->getJson('/api/v1/subscriber/follow-ups?status=open')
        ->assertOk()
        ->assertJsonPath('data.kpis.open', 0)
        ->assertJsonCount(0, 'data.follow_ups');
});

it('starts and resumes a single sale cart per exam', function () {
    $ctx = followUpContext();

    $followUp = ExamFollowUp::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'prescription_id' => Prescription::factory()->create([
            'subscriber_id' => $ctx['user']->subscriber_id,
            'branch_id' => $ctx['branch']->id,
            'customer_id' => $ctx['customer']->id,
            'examiner_id' => $ctx['examiner']->id,
            'needs_glasses' => true,
        ])->id,
    ]);

    $first = $this->postJson('/api/v1/subscriber/follow-ups/'.$followUp->id.'/start-sale')
        ->assertOk()
        ->assertJsonPath('data.resumed', false)
        ->assertJsonPath('data.hold.prescription_id', $followUp->prescription_id);

    $holdId = (int) $first->json('data.hold.id');

    $this->postJson('/api/v1/subscriber/follow-ups/'.$followUp->id.'/start-sale')
        ->assertOk()
        ->assertJsonPath('data.resumed', true)
        ->assertJsonPath('data.hold.id', $holdId);

    expect(SaleHold::query()->where('prescription_id', $followUp->prescription_id)->count())->toBe(1)
        ->and($followUp->fresh()->sale_hold_id)->toBe($holdId);
});

it('closes an open follow-up with a reason', function () {
    $ctx = followUpContext();

    $followUp = ExamFollowUp::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'prescription_id' => Prescription::factory()->create([
            'subscriber_id' => $ctx['user']->subscriber_id,
            'branch_id' => $ctx['branch']->id,
            'customer_id' => $ctx['customer']->id,
            'examiner_id' => $ctx['examiner']->id,
        ])->id,
    ]);

    $this->postJson('/api/v1/subscriber/follow-ups/'.$followUp->id.'/close', [
        'reason' => ExamFollowUpCloseReason::Later->value,
        'note' => 'راجع الأسبوع الجاي',
    ])
        ->assertOk()
        ->assertJsonPath('data.follow_up.status', ExamFollowUpStatus::Closed->value)
        ->assertJsonPath('data.follow_up.reason', ExamFollowUpCloseReason::Later->value);

    expect($followUp->fresh()->closed_by)->toBe($ctx['user']->id);
});

it('marks follow-up sold when a sale references the prescription', function () {
    $ctx = followUpContext();
    app(CategoryService::class)->ensureDefaults($ctx['user']->subscriber);

    $frameId = (int) $ctx['user']->subscriber->categories()->where('slug', 'frame')->value('id');

    $product = $this->postJson('/api/v1/subscriber/products', [
        'category_id' => $frameId,
        'name' => 'كلوب ماستر',
        'brand_name' => 'Ray-Ban',
        'sku' => 'FR-RB5154',
        'price' => 69000,
        'cost' => 38000,
        'min_stock' => 1,
        'opening_stock' => [
            ['branch_id' => $ctx['branch']->id, 'qty' => 5],
        ],
    ])->assertCreated()->json('data.product');

    $prescription = Prescription::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'needs_glasses' => true,
    ]);

    $followUp = ExamFollowUp::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'prescription_id' => $prescription->id,
    ]);

    $sale = $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'prescription_id' => $prescription->id,
        'lines' => [
            ['product_id' => $product['id'], 'qty' => 1],
        ],
        'discount' => 0,
        'insurance_share' => 0,
        'payments' => [
            ['method' => 'cash', 'amount' => 79350],
        ],
    ])->assertCreated();

    $fresh = $followUp->fresh();

    expect($fresh->status->value)->toBe(ExamFollowUpStatus::Sold->value)
        ->and($fresh->invoice_id)->toBe($sale->json('data.invoice.id'));
});

it('hides other tenant follow-ups', function () {
    $ctx = followUpContext();

    ExamFollowUp::factory()->create();

    $this->getJson('/api/v1/subscriber/follow-ups')
        ->assertOk()
        ->assertJsonCount(0, 'data.follow_ups');
});
