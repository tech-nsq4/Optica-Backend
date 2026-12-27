<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Product;
use App\Models\Subscriber\Transfer;
use App\Models\Subscriber\TransferItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransferItem>
 */
class TransferItemFactory extends Factory
{
    protected $model = TransferItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transfer_id' => Transfer::factory(),
            'product_id' => function (array $attributes) {
                /** @var Transfer $transfer */
                $transfer = Transfer::query()->findOrFail($attributes['transfer_id']);

                return Product::factory()->create([
                    'subscriber_id' => $transfer->subscriber_id,
                ])->id;
            },
            'qty' => 1,
            'received_qty' => null,
        ];
    }
}
