<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\PayrollLine;
use App\Models\Subscriber\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollLine>
 */
class PayrollLineFactory extends Factory
{
    protected $model = PayrollLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payroll_run_id' => PayrollRun::factory(),
            'user_id' => User::factory(),
            'salary' => 500_000,
            'commission' => 20_000,
            'advance_deduction' => 0,
            'net' => 520_000,
        ];
    }
}
