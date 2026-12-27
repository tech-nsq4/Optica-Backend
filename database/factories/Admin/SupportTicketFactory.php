<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\SupportTicketPriority;
use App\Enums\Admin\SupportTicketStatus;
use App\Models\Admin\SupportTicket;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    protected $model = SupportTicket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numberBetween(2000, 999999),
            'subscriber_id' => Subscriber::factory(),
            'user_id' => function (array $attributes) {
                return User::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'subject' => fake()->sentence(6),
            'priority' => SupportTicketPriority::Normal,
            'status' => SupportTicketStatus::Open,
            'assignee_id' => null,
            'context' => null,
            'first_response_at' => null,
            'last_message_at' => now(),
            'closed_at' => null,
            'closed_by_admin_id' => null,
        ];
    }

    public function urgent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'priority' => SupportTicketPriority::Urgent,
        ]);
    }

    public function waitingShop(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SupportTicketStatus::WaitingShop,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SupportTicketStatus::Closed,
            'closed_at' => now(),
        ]);
    }
}
