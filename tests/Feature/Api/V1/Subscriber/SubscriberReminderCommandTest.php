<?php

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\AppointmentType;
use App\Enums\Subscriber\PreferredChannel;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\SubscriberSetting;
use App\Models\User;
use App\Services\Messaging\FakeMessageGateway;
use App\Services\Subscriber\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends appointment reminders for bookings in the next 24 hours', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'name' => 'الملز']);
    $examiner = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'د. سارة',
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'فهد',
        'phone' => '551112233',
        'preferred_channel' => PreferredChannel::Sms,
    ]);

    app(SettingsService::class)->ensureDefaults($subscriber);

    $appointment = Appointment::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'examiner_id' => $examiner->id,
        'type' => AppointmentType::Exam,
        'status' => AppointmentStatus::Booked,
        'starts_at' => now()->addHours(6),
        'send_reminder' => true,
        'reminder_sent_at' => null,
    ]);

    $this->artisan('subscriber:send-reminders')
        ->assertSuccessful();

    expect($appointment->fresh()->reminder_sent_at)->not->toBeNull()
        ->and(NotificationLog::query()->where('template', 'appointment_reminder')->where('status', 'sent')->count())->toBe(1)
        ->and(app(FakeMessageGateway::class)->sent)->not->toBeEmpty();
});

it('sends annual exam reminders when enabled and due', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-optics']);
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    $examiner = User::factory()->forSubscriber($subscriber)->create(['default_branch_id' => $branch->id]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'phone' => '559998877',
        'preferred_channel' => PreferredChannel::Whatsapp,
    ]);

    $settings = app(SettingsService::class);
    $settings->ensureDefaults($subscriber);

    $messages = SubscriberSetting::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('key', SubscriberSetting::KEY_MESSAGES)
        ->value('value');
    $messages['annual_exam_reminder']['enabled'] = true;
    SubscriberSetting::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('key', SubscriberSetting::KEY_MESSAGES)
        ->update(['value' => $messages]);

    Prescription::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'examiner_id' => $examiner->id,
        'type' => PrescriptionType::Distance,
        'status' => PrescriptionStatus::Final,
        'examined_at' => now()->subDays(400),
    ]);

    $this->artisan('subscriber:send-reminders')->assertSuccessful();

    expect(NotificationLog::query()->where('template', 'annual_exam_reminder')->where('status', 'sent')->count())->toBe(1);
});
