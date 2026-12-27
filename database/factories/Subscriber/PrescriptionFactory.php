<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prescription>
 */
class PrescriptionFactory extends Factory
{
    protected $model = Prescription::class;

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
            'appointment_id' => null,
            'amended_from_id' => null,
            'type' => PrescriptionType::Distance,
            'status' => PrescriptionStatus::Final,
            'needs_glasses' => true,
            'od_sph' => -2.25,
            'od_cyl' => -0.75,
            'od_axis' => 180,
            'od_add' => null,
            'od_prism' => null,
            'od_base' => null,
            'od_va' => '6/6',
            'os_sph' => -2.00,
            'os_cyl' => -0.50,
            'os_axis' => 170,
            'os_add' => null,
            'os_prism' => null,
            'os_base' => null,
            'os_va' => '6/6',
            'pd_far' => 63.00,
            'pd_near' => null,
            'pd_od' => 31.50,
            'pd_os' => 31.50,
            'iop_od' => 15.00,
            'iop_os' => 16.00,
            'k_readings' => null,
            'cl_bc' => null,
            'cl_dia' => null,
            'cl_brand' => null,
            'notes' => null,
            'amend_reason' => null,
            'examined_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => [
            'status' => PrescriptionStatus::Draft,
        ]);
    }
}
