<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    protected $model = JournalEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'branch_id' => Branch::factory(),
            'number' => 'JE-'.fake()->unique()->numerify('####'),
            'entry_date' => now('Asia/Riyadh')->toDateString(),
            'notes' => fake()->optional()->sentence(),
            'total' => 10000,
        ];
    }
}
