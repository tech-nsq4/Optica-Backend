<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\CustomerGender;
use App\Enums\Subscriber\PreferredChannel;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'name' => fake()->name(),
            'phone' => '5'.fake()->unique()->numerify('########'),
            'national_id' => fake()->optional()->numerify('1#########'),
            'birth_date' => fake()->optional()->date(),
            'gender' => fake()->optional()->randomElement(CustomerGender::cases()),
            'preferred_channel' => PreferredChannel::Whatsapp,
            'is_business' => false,
            'vat_number' => null,
            'cr_number' => null,
            'address' => null,
            'marketing_consent' => false,
            'health_data_consent' => true,
            'last_branch_id' => null,
            'total_purchases' => 0,
            'archived_at' => null,
        ];
    }

    public function forSubscriber(Subscriber $subscriber): static
    {
        return $this->state(fn (): array => [
            'subscriber_id' => $subscriber->id,
        ]);
    }

    public function business(): static
    {
        return $this->state(fn (): array => [
            'is_business' => true,
            'vat_number' => '3'.fake()->numerify('#############').'3',
            'cr_number' => fake()->numerify('##########'),
            'address' => [
                'building_no' => '1234',
                'street' => 'Street',
                'district' => 'District',
                'city' => 'Riyadh',
                'postal_code' => '12345',
            ],
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => [
            'archived_at' => now(),
        ]);
    }
}
