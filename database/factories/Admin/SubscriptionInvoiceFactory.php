<?php

namespace Database\Factories\Admin;

use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Models\Admin\SubscriptionInvoice;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionInvoice>
 */
class SubscriptionInvoiceFactory extends Factory
{
    protected $model = SubscriptionInvoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $pretax = 24900;
        $tax = (int) round($pretax * 0.15);

        return [
            'subscriber_id' => Subscriber::factory(),
            'subscription_id' => null,
            'number' => 'SUB-'.now()->format('Y-m').'-'.fake()->unique()->numerify('####'),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'period_label' => now()->translatedFormat('F'),
            'pretax_amount' => $pretax,
            'tax_amount' => $tax,
            'total_amount' => $pretax + $tax,
            'currency' => 'SAR',
            'payment_method' => 'mada',
            'payment_method_label' => 'مدى •••• 9012',
            'card_last4' => '9012',
            'status' => SubscriptionInvoiceStatus::Paid,
            'attempt_count' => 1,
            'max_attempts' => 4,
            'last_attempt_at' => now(),
            'due_at' => now()->startOfMonth(),
            'paid_at' => now(),
            'failure_reason' => null,
            'payment_link_url' => null,
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionInvoiceStatus::Failed,
            'attempt_count' => 2,
            'paid_at' => null,
            'failure_reason' => 'insufficient_funds',
            'due_at' => now()->subDays(9),
            'last_attempt_at' => now()->subDay(),
        ]);
    }

    public function open(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionInvoiceStatus::Open,
            'attempt_count' => 0,
            'paid_at' => null,
            'failure_reason' => null,
            'last_attempt_at' => null,
        ]);
    }
}
