<?php

namespace Database\Seeders\Shared;

use App\Models\Shared\Insurer;
use Illuminate\Database\Seeder;

class InsurersSeeder extends Seeder
{
    public function run(): void
    {
        $insurers = [
            ['name' => 'Bupa Arabia', 'name_ar' => 'بوبا العربية', 'nphies_payer_id' => 'INS-BUPA', 'sort' => 1],
            ['name' => 'Tawuniya', 'name_ar' => 'التعاونية', 'nphies_payer_id' => 'INS-TAWN', 'sort' => 2],
            ['name' => 'Medgulf', 'name_ar' => 'ميدغلف', 'nphies_payer_id' => 'INS-MDGF', 'sort' => 3],
            ['name' => 'Al Rajhi Takaful', 'name_ar' => 'الراجحي تكافل', 'nphies_payer_id' => 'INS-RJHT', 'sort' => 4],
        ];

        foreach ($insurers as $insurer) {
            Insurer::query()->updateOrCreate(
                ['nphies_payer_id' => $insurer['nphies_payer_id']],
                [
                    ...$insurer,
                    'is_active' => true,
                ],
            );
        }
    }
}
