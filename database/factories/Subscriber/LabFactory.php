<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lab>
 */
class LabFactory extends Factory
{
    protected $model = Lab::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'name' => fake()->company().' Lab',
            'phone' => '5'.fake()->numerify('########'),
            'email' => fake()->optional()->safeEmail(),
            'is_internal' => false,
            'is_active' => true,
        ];
    }

    public function forSubscriber(Subscriber $subscriber): static
    {
        return $this->state(fn (): array => [
            'subscriber_id' => $subscriber->id,
        ]);
    }

    public function internal(): static
    {
        return $this->state(fn (): array => [
            'name' => 'المعمل الداخلي',
            'is_internal' => true,
        ]);
    }
}
