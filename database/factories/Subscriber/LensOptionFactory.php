<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\LensOptionKind;
use App\Models\Subscriber\LensOption;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LensOption>
 */
class LensOptionFactory extends Factory
{
    protected $model = LensOption::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'kind' => LensOptionKind::LensType,
            'name' => fake()->unique()->words(2, true),
            'is_active' => true,
            'sort' => 0,
        ];
    }

    public function forSubscriber(Subscriber $subscriber): static
    {
        return $this->state(fn (): array => [
            'subscriber_id' => $subscriber->id,
        ]);
    }

    public function coating(): static
    {
        return $this->state(fn (): array => [
            'kind' => LensOptionKind::Coating,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
