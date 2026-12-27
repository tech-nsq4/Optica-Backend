<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\AnnouncementType;
use App\Models\Admin\Announcement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Announcement>
 */
class AnnouncementFactory extends Factory
{
    protected $model = Announcement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message' => fake()->sentence(),
            'type' => AnnouncementType::Info,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(7)->toDateString(),
            'published_at' => now(),
            'created_by_admin_id' => null,
        ];
    }
}
