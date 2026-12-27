<?php

namespace Database\Factories\Subscriber;

use App\Models\Subscriber\JournalTemplate;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JournalTemplate>
 */
class JournalTemplateFactory extends Factory
{
    protected $model = JournalTemplate::class;

    /**
     * Lines reference ledger accounts of the subscriber, so callers pass them in.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscriber_id' => Subscriber::factory(),
            'name' => 'قالب '.fake()->unique()->numerify('###'),
            'notes' => null,
            'lines' => [],
        ];
    }
}
