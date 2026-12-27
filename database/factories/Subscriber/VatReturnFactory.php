<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\VatReturn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VatReturn>
 */
class VatReturnFactory extends Factory
{
    protected $model = VatReturn::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $periodTo = now('Asia/Riyadh')->subMonthNoOverflow()->endOfMonth();

        return [
            'subscriber_id' => Subscriber::factory(),
            'period_from' => $periodTo->copy()->startOfMonth()->toDateString(),
            'period_to' => $periodTo->toDateString(),
            'output_vat' => 15000,
            'input_vat' => 5000,
            'net_vat' => 10000,
            'closed_by' => null,
            'closed_at' => now(),
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'paid_at' => $attributes['period_to'],
            'payment_account' => 'bank',
        ]);
    }
}
