<?php

namespace Database\Factories\Subscriber;

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceSubtype;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\ZatcaDocumentStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subscriber = Subscriber::factory();

        return [
            'uuid' => (string) Str::uuid(),
            'subscriber_id' => $subscriber,
            'branch_id' => function (array $attributes) {
                return Branch::factory()->create([
                    'subscriber_id' => $attributes['subscriber_id'],
                ])->id;
            },
            'customer_id' => null,
            'number' => 'INV-'.fake()->unique()->numerify('####'),
            'type' => InvoiceType::Sale,
            'subtype' => InvoiceSubtype::Simplified,
            'idempotency_key' => (string) Str::uuid(),
            'gross' => 10000,
            'discount' => 0,
            'taxable' => 10000,
            'vat' => 1500,
            'total' => 11500,
            'insurance_share' => 0,
            'paid' => 11500,
            'payment_status' => InvoicePaymentStatus::Paid,
            'seller_snapshot' => null,
            'buyer_snapshot' => null,
            'zatca_status' => ZatcaDocumentStatus::Pending,
            'issued_at' => now(),
            'cashier_id' => null,
        ];
    }
}
