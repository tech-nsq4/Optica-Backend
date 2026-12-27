<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('FR-????##')),
            'barcode' => fake()->unique()->ean13(),
            'category_id' => function (array $attributes) {
                return Category::factory()->frame()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'brand_id' => function (array $attributes) {
                return Brand::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'name' => fake()->words(2, true),
            'attributes' => [
                'size_a' => 51,
                'bridge' => 21,
                'temple' => 145,
                'color' => 'Black',
            ],
            'cost' => 38000,
            'price' => 69000,
            'vat_category' => VatCategory::Standard,
            'track_stock' => true,
            'made_to_order' => false,
            'min_stock' => 3,
            'is_active' => true,
            'archived_at' => null,
        ];
    }

    public function forSubscriber(Subscriber $subscriber): static
    {
        return $this->state(fn (): array => [
            'subscriber_id' => $subscriber->id,
        ]);
    }

    public function service(): static
    {
        return $this->state(function (array $attributes): array {
            return [
                'category_id' => Category::factory()->service()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id,
                'brand_id' => null,
                'track_stock' => false,
                'made_to_order' => false,
                'barcode' => null,
            ];
        });
    }
}
