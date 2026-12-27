<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Brand>
 */
class BrandFactory extends Factory
{
    protected $model = Brand::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'name' => fake()->unique()->company(),
            'is_active' => true,
        ];
    }
}
