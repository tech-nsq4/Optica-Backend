<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\ClaimSource;
use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\ClaimType;
use App\Models\Shared\Insurer;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Claim>
 */
class ClaimFactory extends Factory
{
    protected $model = Claim::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subscriber = Subscriber::factory()->active()->create();
        $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
        $customer = Customer::factory()->create(['subscriber_id' => $subscriber->id]);
        $insurer = Insurer::factory()->create();

        return [
            'uuid' => (string) Str::uuid(),
            'subscriber_id' => $subscriber->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'insurer_id' => $insurer->id,
            'invoice_id' => null,
            'prescription_id' => null,
            'preauth_id' => null,
            'number' => 'CLM-'.$this->faker->unique()->numberBetween(1000, 9999),
            'type' => ClaimType::Claim,
            'status' => ClaimStatus::Draft,
            'source' => ClaimSource::Draft,
            'amount' => 80000,
            'approved_amount' => null,
            'gateway_ref' => null,
            'rejection_reason' => null,
            'response' => null,
            'eligibility_snapshot' => null,
            'submitted_at' => null,
            'decided_at' => null,
            'paid_at' => null,
            'paid_reference' => null,
            'created_by' => null,
        ];
    }
}
