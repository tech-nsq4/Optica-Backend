<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\DepreciationRun;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepreciationRun>
 */
class DepreciationRunFactory extends Factory
{
    protected $model = DepreciationRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $month = now('Asia/Riyadh')->subMonthNoOverflow();

        return [
            'subscriber_id' => Subscriber::factory(),
            'month' => $month->format('Y-m'),
            'period_to' => $month->copy()->endOfMonth()->toDateString(),
            'total' => 20_000,
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'cancelled_at' => now(),
            'cancel_reason' => 'خطأ في الإهلاك',
        ]);
    }
}
