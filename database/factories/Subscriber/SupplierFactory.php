<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'name' => fake()->unique()->company(),
            'phone' => '5'.fake()->numerify('########'),
            'email' => fake()->optional()->companyEmail(),
            'vat_number' => fake()->optional()->numerify('3##############3'),
            'payment_terms_days' => fake()->randomElement([0, 15, 30, 60]),
            'notes' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }
}
