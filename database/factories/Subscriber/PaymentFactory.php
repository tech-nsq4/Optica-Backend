<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => function (array $attributes) {
                return Invoice::query()->findOrFail($attributes['invoice_id'])->subscriber_id;
            },
            'invoice_id' => Invoice::factory(),
            'method' => PaymentMethod::Cash,
            'amount' => 11500,
            'reference' => null,
            'status' => PaymentStatus::Captured,
            'meta' => null,
            'user_id' => null,
        ];
    }
}
