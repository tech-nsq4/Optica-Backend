<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\AppointmentType;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    protected $model = Appointment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subscriber = Subscriber::factory();

        return [
            'subscriber_id' => $subscriber,
            'branch_id' => function (array $attributes) {
                return Branch::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'customer_id' => function (array $attributes) {
                return Customer::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'examiner_id' => function (array $attributes) {
                return User::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'type' => AppointmentType::Exam,
            'starts_at' => now()->setTime(10, 0)->seconds(0),
            'duration_min' => 30,
            'status' => AppointmentStatus::Booked,
            'order_id' => null,
            'reminder_sent_at' => null,
            'send_reminder' => true,
            'notes' => null,
        ];
    }
}
