<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\PayrollRun;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollRun>
 */
class PayrollRunFactory extends Factory
{
    protected $model = PayrollRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $month = now('Asia/Riyadh')->subMonthNoOverflow();

        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'month' => $month->format('Y-m'),
            'period_from' => $month->copy()->startOfMonth()->toDateString(),
            'period_to' => $month->copy()->endOfMonth()->toDateString(),
            'total_salary' => 500_000,
            'total_commission' => 20_000,
            'total_deduction' => 0,
            'total_net' => 520_000,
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
