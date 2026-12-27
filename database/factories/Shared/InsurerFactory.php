<?php

namespace Database\Factories\Shared;

use App\Models\Shared\Insurer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Insurer>
 */
class InsurerFactory extends Factory
{
    protected $model = Insurer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'name_ar' => $name,
            'nphies_payer_id' => 'INS-'.Str::upper(Str::random(4)),
            'is_active' => true,
            'sort' => 1,
        ];
    }
}
