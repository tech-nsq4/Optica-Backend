<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $amountDue = (int) $this->total - (int) $this->insurance_share;
        $balanceDue = max(0, $amountDue - (int) $this->paid);

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'number' => $this->number,
            'type' => $this->type?->value,
            'subtype' => $this->subtype?->value,
            'original_invoice_id' => $this->original_invoice_id,
            'original_invoice' => $this->whenLoaded('originalInvoice', fn (): ?array => $this->originalInvoice === null ? null : [
                'id' => $this->originalInvoice->id,
                'number' => $this->originalInvoice->number,
                'type' => $this->originalInvoice->type?->value,
            ]),
            'idempotency_key' => $this->idempotency_key,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn (): ?array => $this->branch === null ? null : [
                'id' => $this->branch->id,
                'code' => $this->branch->code,
                'name' => $this->branch->name,
            ]),
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn (): ?array => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
                'is_business' => (bool) $this->customer->is_business,
            ]),
            'gross' => (int) $this->gross,
            'discount' => (int) $this->discount,
            'taxable' => (int) $this->taxable,
            'vat' => (int) $this->vat,
            'total' => (int) $this->total,
            'insurance_share' => (int) $this->insurance_share,
            'amount_due' => $amountDue,
            'paid' => (int) $this->paid,
            'balance_due' => $balanceDue,
            'payment_status' => $this->payment_status?->value,
            'return_reason' => $this->return_reason?->value,
            'return_note' => $this->return_note,
            'zatca_status' => $this->zatca_status?->value,
            'currency' => 'SAR',
            'seller_snapshot' => $this->when(
                $this->relationLoaded('lines') || $this->relationLoaded('payments'),
                fn () => $this->seller_snapshot,
            ),
            'buyer_snapshot' => $this->when(
                $this->relationLoaded('lines') || $this->relationLoaded('payments'),
                fn () => $this->buyer_snapshot,
            ),
            'issued_at' => $this->issued_at?->toIso8601String(),
            'cashier' => $this->whenLoaded('cashier', fn (): ?array => $this->cashier === null ? null : [
                'id' => $this->cashier->id,
                'name' => $this->cashier->name,
            ]),
            'salesperson_id' => $this->salesperson_id,
            'salesperson' => $this->whenLoaded('salesperson', fn (): ?array => $this->salesperson === null ? null : [
                'id' => $this->salesperson->id,
                'name' => $this->salesperson->name,
            ]),
            'commission_rate' => $this->commission_rate !== null ? (float) $this->commission_rate : null,
            'commission_amount' => (int) $this->commission_amount,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($line): array => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'sku' => $line->sku,
                'name' => $line->name,
                'qty' => (int) $line->qty,
                'unit_price' => (int) $line->unit_price,
                'discount' => (int) $line->discount,
                'taxable' => (int) $line->taxable,
                'vat_category' => $line->vat_category?->value,
                'vat_rate' => (int) $line->vat_rate,
                'vat' => (int) $line->vat,
                'total' => (int) $line->total,
            ])->values()->all()),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment): array => [
                'id' => $payment->id,
                'method' => $payment->method?->value,
                'amount' => (int) $payment->amount,
                'reference' => $payment->reference,
                'status' => $payment->status?->value,
                'meta' => $payment->meta,
            ])->values()->all()),
            'order' => $this->whenLoaded('order', fn (): ?array => $this->order === null
                ? null
                : [
                    'id' => $this->order->id,
                    'number' => $this->order->number,
                    'stage' => $this->order->stage?->value,
                    'due_at' => $this->order->due_at?->toDateString(),
                    'lab' => $this->order->relationLoaded('lab') && $this->order->lab !== null
                        ? [
                            'id' => $this->order->lab->id,
                            'name' => $this->order->lab->name,
                        ]
                        : null,
                    'balance_due' => $this->order->balanceDue(),
                ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
