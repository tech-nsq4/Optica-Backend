<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\VatReturn;
use App\Models\Subscriber\VatReturnLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VatReturnLine>
 */
class VatReturnLineFactory extends Factory
{
    protected $model = VatReturnLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vat_return_id' => VatReturn::factory(),
            'branch_id' => Branch::factory(),
            'output_vat' => 15000,
            'input_vat' => 5000,
            'net_vat' => 10000,
        ];
    }
}
