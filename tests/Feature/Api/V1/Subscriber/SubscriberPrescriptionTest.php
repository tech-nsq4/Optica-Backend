<?php

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, customer: Customer, examiner: User}
 */
function prescriptionContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'name' => 'د. ليان المالكي',
        'title' => 'أخصائية بصريات',
    ]);
    $examiner = $user;
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'customer', 'examiner');
}

it('lists prescriptions with filters and kpis', function () {
    $ctx = prescriptionContext();

    Prescription::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'type' => PrescriptionType::Distance,
        'status' => PrescriptionStatus::Final,
        'examined_at' => now(),
    ]);

    Prescription::factory()->draft()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'examined_at' => now(),
        'od_sph' => -4.75,
        'pd_far' => 64,
    ]);

    $this->getJson('/api/v1/subscriber/prescriptions?period=today&status=final')
        ->assertOk()
        ->assertJsonPath('data.kpis.today', 2)
        ->assertJsonPath('data.kpis.today_final', 1)
        ->assertJsonPath('data.kpis.today_draft', 1)
        ->assertJsonCount(1, 'data.prescriptions')
        ->assertJsonPath('data.prescriptions.0.customer.name', 'سارة العتيبي')
        ->assertJsonPath('data.prescriptions.0.od.summary', '−2.25 / −0.75 × 180');

    $this->getJson('/api/v1/subscriber/prescriptions?customer_id='.$ctx['customer']->id)
        ->assertOk()
        ->assertJsonCount(2, 'data.prescriptions');
});

it('returns create context with previous prescription', function () {
    $ctx = prescriptionContext();

    Prescription::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'od_sph' => -2.00,
        'examined_at' => now()->subYear(),
    ]);

    $this->getJson('/api/v1/subscriber/prescriptions/create?customer_id='.$ctx['customer']->id)
        ->assertOk()
        ->assertJsonPath('data.customer.id', $ctx['customer']->id)
        ->assertJsonPath('data.previous.od.sph', -2)
        ->assertJsonPath('data.defaults.examiner_id', $ctx['examiner']->id)
        ->assertJsonPath('data.examiners.0.id', $ctx['examiner']->id);
});

it('stores a final prescription and can complete a draft', function () {
    $ctx = prescriptionContext();

    $created = $this->postJson('/api/v1/subscriber/prescriptions', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => 'distance',
        'status' => 'draft',
        'od_sph' => -4.75,
        'od_cyl' => -1.25,
        'od_axis' => 10,
        'os_sph' => -5.00,
        'os_cyl' => -1.00,
        'os_axis' => 175,
        'pd_far' => 64,
        'notes' => 'مسودة',
    ])
        ->assertCreated()
        ->assertJsonPath('data.prescription.status', 'draft');

    $id = $created->json('data.prescription.id');

    $this->patchJson('/api/v1/subscriber/prescriptions/'.$id, [
        'status' => 'final',
        'notes' => 'نهائية',
        'od_sph' => -4.75,
        'od_cyl' => -1.25,
        'od_axis' => 10,
        'os_sph' => -5.00,
        'os_cyl' => -1.00,
        'os_axis' => 175,
        'pd_far' => 64,
    ])
        ->assertOk()
        ->assertJsonPath('data.prescription.status', 'final')
        ->assertJsonPath('data.prescription.notes', 'نهائية');
});

it('validates rx rules and rejects invalid axis', function () {
    $ctx = prescriptionContext();

    $this->postJson('/api/v1/subscriber/prescriptions', [
        'customer_id' => $ctx['customer']->id,
        'type' => 'distance',
        'status' => 'final',
        'od_sph' => -4.70,
        'pd_far' => 64,
    ])->assertUnprocessable();

    $this->postJson('/api/v1/subscriber/prescriptions', [
        'customer_id' => $ctx['customer']->id,
        'type' => 'distance',
        'status' => 'final',
        'od_cyl' => -1.00,
        'od_axis' => 195,
        'od_sph' => -1.00,
        'pd_far' => 64,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['od_axis']);
});

it('shows prescription with previous comparison and amends finals', function () {
    $ctx = prescriptionContext();

    $old = Prescription::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'od_sph' => -2.00,
        'os_sph' => -2.00,
        'examined_at' => now()->subYear(),
    ]);

    $current = Prescription::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'od_sph' => -2.25,
        'os_sph' => -2.00,
        'examined_at' => now(),
    ]);

    Order::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'prescription_id' => $current->id,
        'number' => 'J-1045',
        'cashier_id' => $ctx['user']->id,
    ]);

    $this->getJson('/api/v1/subscriber/prescriptions/'.$current->id)
        ->assertOk()
        ->assertJsonPath('data.prescription.previous.id', $old->id)
        ->assertJsonPath('data.prescription.order.number', 'J-1045');

    $this->postJson('/api/v1/subscriber/prescriptions/'.$current->id.'/amend', [
        'amend_reason' => 'تصحيح محور OS',
        'os_axis' => 165,
        'status' => 'final',
    ])
        ->assertCreated()
        ->assertJsonPath('data.prescription.amended_from_id', $current->id)
        ->assertJsonPath('data.prescription.amend_reason', 'تصحيح محور OS')
        ->assertJsonPath('data.prescription.os.axis', 165)
        ->assertJsonPath('data.prescription.od.sph', -2.25);

    expect(Prescription::query()->count())->toBe(3);
});

it('links appointment and marks it done when exam is finalized', function () {
    $ctx = prescriptionContext();

    $appointment = Appointment::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'status' => AppointmentStatus::Arrived,
        'starts_at' => now()->setTime(16, 0),
    ]);

    $this->postJson('/api/v1/subscriber/prescriptions', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'appointment_id' => $appointment->id,
        'type' => 'distance',
        'status' => 'final',
        'od_sph' => -1.25,
        'pd_far' => 65,
    ])
        ->assertCreated()
        ->assertJsonPath('data.prescription.appointment_id', $appointment->id);

    expect($appointment->fresh()->status)->toBe(AppointmentStatus::Done);
});
