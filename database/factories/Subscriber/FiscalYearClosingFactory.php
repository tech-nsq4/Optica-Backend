<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\FiscalYearClosing;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FiscalYearClosing>
 */
class FiscalYearClosingFactory extends Factory
{
    protected $model = FiscalYearClosing::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $year = (int) now('Asia/Riyadh')->subYear()->year;

        return [
            'subscriber_id' => Subscriber::factory(),
            'year' => $year,
            'closed_through' => $year.'-12-31',
            'net_profit' => 0,
            'closed_by' => null,
            'closed_at' => now(),
            'reopened_at' => null,
            'reopened_by' => null,
            'reopen_reason' => null,
        ];
    }

    public function reopened(): static
    {
        return $this->state(fn (): array => [
            'reopened_at' => now(),
            'reopen_reason' => 'تصحيح',
        ]);
    }
}
