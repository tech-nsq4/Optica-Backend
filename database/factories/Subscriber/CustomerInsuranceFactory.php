<?php

namespace Database\Factories\Subscriber;

use App\Models\Shared\Insurer;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\CustomerInsurance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerInsurance>
 */
class CustomerInsuranceFactory extends Factory
{
    protected $model = CustomerInsurance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'insurer_id' => Insurer::factory(),
            'policy_no' => 'POL-'.fake()->numerify('######'),
            'member_no' => fake()->optional()->numerify('########-##'),
            'class' => fake()->optional()->randomElement(['VIP', 'A', 'B']),
            'optical_cap' => fake()->optional()->numberBetween(20000, 100000),
            'starts_at' => now()->subMonths(2)->toDateString(),
            'expires_at' => now()->addYear()->toDateString(),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subYears(2)->toDateString(),
            'expires_at' => now()->subMonth()->toDateString(),
        ]);
    }
}
