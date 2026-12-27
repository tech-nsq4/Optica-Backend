<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\ExamFollowUpCloseReason;
use App\Enums\Subscriber\ExamFollowUpStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\ExamFollowUp;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamFollowUp>
 */
class ExamFollowUpFactory extends Factory
{
    protected $model = ExamFollowUp::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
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
            'prescription_id' => function (array $attributes) {
                return Prescription::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                    'branch_id' => $attributes['branch_id'],
                    'customer_id' => $attributes['customer_id'],
                    'needs_glasses' => true,
                ])->id;
            },
            'status' => ExamFollowUpStatus::Open,
            'reason' => null,
            'note' => null,
            'invoice_id' => null,
            'sale_hold_id' => null,
            'closed_by' => null,
            'closed_at' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => ExamFollowUpStatus::Closed,
            'reason' => ExamFollowUpCloseReason::Later,
            'closed_at' => now(),
        ]);
    }

    public function sold(): static
    {
        return $this->state(fn (): array => [
            'status' => ExamFollowUpStatus::Sold,
            'closed_at' => now(),
        ]);
    }
}
