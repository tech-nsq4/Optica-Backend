<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Category;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'subscriber_id' => Subscriber::factory(),
            'name' => Str::title($name),
            'name_ar' => $name,
            'slug' => Str::slug($name),
            'requires_brand' => true,
            'track_stock_default' => true,
            'sort' => 10,
            'is_system' => false,
            'is_active' => true,
        ];
    }

    public function service(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Service',
            'name_ar' => 'خدمة',
            'slug' => 'service',
            'requires_brand' => false,
            'track_stock_default' => false,
            'is_system' => true,
            'sort' => 6,
        ]);
    }

    public function frame(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Frame',
            'name_ar' => 'إطار',
            'slug' => 'frame',
            'requires_brand' => true,
            'track_stock_default' => true,
            'is_system' => true,
            'sort' => 1,
        ]);
    }
}
