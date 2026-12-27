<?php

namespace Database\Seeders\Shared;

use App\Models\Shared\VatRate;
use Illuminate\Database\Seeder;

class VatRatesSeeder extends Seeder
{
    public function run(): void
    {
        VatRate::query()->updateOrCreate(
            ['effective_from' => '2020-07-01'],
            [
                'rate' => 15.00,
                'created_by_admin_id' => null,
            ],
        );
    }
}
