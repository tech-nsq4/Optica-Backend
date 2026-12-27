<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\SupportMessageAuthorType;
use App\Models\Admin\SupportMessage;
use App\Models\Admin\SupportTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportMessage>
 */
class SupportMessageFactory extends Factory
{
    protected $model = SupportMessage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_id' => SupportTicket::factory(),
            'author_type' => SupportMessageAuthorType::TenantUser,
            'author_user_id' => function (array $attributes) {
                $ticket = SupportTicket::query()->find($attributes['ticket_id']);

                return $ticket?->user_id;
            },
            'author_admin_id' => null,
            'body' => fake()->paragraph(),
            'attachments' => null,
        ];
    }
}
