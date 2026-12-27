<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'code' => 'B'.fake()->unique()->numerify('##'),
            'name' => 'Branch '.fake()->city(),
            'building_no' => '1234',
            'street' => 'Street',
            'district' => 'District',
            'city' => 'Riyadh',
            'postal_code' => '12345',
            'zatca_status' => 'not_linked',
            'is_active' => true,
        ];
    }
}
