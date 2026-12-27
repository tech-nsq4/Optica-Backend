<?php

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\AppointmentType;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\StaffSchedule;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, customer: Customer, examiner: User, date: string}
 */
function appointmentContext(): array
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
        'name' => 'مدير الفرع',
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

    // 2026-11-03 is Tuesday (day_of_week = 2)
    $date = '2026-11-03';

    StaffSchedule::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'examiner_id' => $examiner->id,
        'day_of_week' => 2,
        'starts_at' => '09:00:00',
        'ends_at' => '21:00:00',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'customer', 'examiner', 'date');
}

it('lists the day board by examiner', function () {
    $ctx = appointmentContext();

    Appointment::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'type' => AppointmentType::Exam,
        'starts_at' => $ctx['date'].' 09:30:00',
        'duration_min' => 30,
        'status' => AppointmentStatus::Done,
    ]);

    $this->getJson('/api/v1/subscriber/appointments?date='.$ctx['date'].'&view=day&branch_id='.$ctx['branch']->id)
        ->assertOk()
        ->assertJsonPath('data.date', $ctx['date'])
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.examiners.0.id', $ctx['examiner']->id)
        ->assertJsonPath('data.examiners.0.schedule.from', '09:00')
        ->assertJsonPath('data.examiners.0.appointments.0.customer.name', 'سارة العتيبي')
        ->assertJsonPath('data.examiners.0.appointments.0.status', 'done');
});

it('returns available slots and skips booked ones', function () {
    $ctx = appointmentContext();

    Appointment::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'starts_at' => $ctx['date'].' 10:00:00',
        'duration_min' => 30,
        'status' => AppointmentStatus::Booked,
    ]);

    $response = $this->getJson(
        '/api/v1/subscriber/appointments/slots?examiner_id='.$ctx['examiner']->id
        .'&date='.$ctx['date']
        .'&type=exam'
        .'&branch_id='.$ctx['branch']->id
    )->assertOk();

    $slots = collect($response->json('data.slots'));
    $ten = $slots->first(fn (array $slot): bool => str_contains($slot['starts_at'], 'T10:00'));
    $tenThirty = $slots->first(fn (array $slot): bool => str_contains($slot['starts_at'], 'T10:30'));

    expect($ten['available'])->toBeFalse()
        ->and($tenThirty['available'])->toBeTrue()
        ->and($response->json('data.duration_min'))->toBe(30);
});

it('books an appointment inside schedule', function () {
    $ctx = appointmentContext();

    $this->postJson('/api/v1/subscriber/appointments', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => 'exam',
        'starts_at' => $ctx['date'].' 17:00:00',
        'send_reminder' => true,
        'notes' => 'تأكيد واتساب',
    ])
        ->assertCreated()
        ->assertJsonPath('data.appointment.type', 'exam')
        ->assertJsonPath('data.appointment.status', 'booked')
        ->assertJsonPath('data.appointment.duration_min', 30)
        ->assertJsonPath('data.appointment.examiner.name', 'د. ليان المالكي')
        ->assertJsonPath('data.appointment.customer.name', 'سارة العتيبي');

    expect(Appointment::query()->count())->toBe(1);
});

it('rejects overlapping bookings and outside schedule', function () {
    $ctx = appointmentContext();

    $this->postJson('/api/v1/subscriber/appointments', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => 'exam',
        'starts_at' => $ctx['date'].' 17:00:00',
    ])->assertCreated();

    $this->postJson('/api/v1/subscriber/appointments', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => 'follow_up',
        'starts_at' => $ctx['date'].' 17:15:00',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['starts_at']);

    $this->postJson('/api/v1/subscriber/appointments', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => 'exam',
        'starts_at' => $ctx['date'].' 21:00:00',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['starts_at']);

    // 2026-11-04 is Wednesday; examiner schedule is Tuesday only.
    $this->postJson('/api/v1/subscriber/appointments', [
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => 'exam',
        'starts_at' => '2026-11-04 10:00:00',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['starts_at'])
        ->assertJsonPath(
            'errors.starts_at.0',
            'Examiner is not scheduled on Wednesday. Available days: Tuesday.',
        );
});

it('updates appointment status and reschedules', function () {
    $ctx = appointmentContext();

    $appointment = Appointment::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $ctx['examiner']->id,
        'starts_at' => $ctx['date'].' 16:00:00',
        'duration_min' => 30,
        'status' => AppointmentStatus::Booked,
    ]);

    $this->patchJson('/api/v1/subscriber/appointments/'.$appointment->id, [
        'status' => 'arrived',
    ])
        ->assertOk()
        ->assertJsonPath('data.appointment.status', 'arrived');

    $this->patchJson('/api/v1/subscriber/appointments/'.$appointment->id, [
        'starts_at' => $ctx['date'].' 18:00:00',
        'status' => 'booked',
    ])
        ->assertOk()
        ->assertJsonPath('data.appointment.status', 'booked');

    expect($appointment->fresh()->starts_at->format('H:i'))->toBe('18:00');
});
