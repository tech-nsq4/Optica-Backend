<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\CouponDiscountType;
use App\Enums\Admin\CouponDuration;
use App\Models\Admin\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('OPTIC####')),
            'discount_type' => CouponDiscountType::Percent,
            'discount_value' => 15,
            'duration' => CouponDuration::FirstThreeMonths,
            'usage_limit' => 50,
            'used_count' => 0,
            'starts_at' => now()->startOfDay(),
            'ends_at' => now()->addMonths(2)->endOfDay(),
            'is_active' => true,
            'created_by_admin_id' => null,
        ];
    }
}
