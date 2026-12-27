<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\PurchaseInvoice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseInvoice
 */
class PurchaseInvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewCost = $this->canViewCost($request);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'supplier_invoice_no' => $this->supplier_invoice_no,
            'invoice_date' => $this->invoice_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->status?->value,
            'payment_status' => $this->paymentFilterStatus(),
            'price_mode' => $this->price_mode?->value,
            'tax_rate' => (float) $this->tax_rate,
            'items_count' => (int) $this->items_count,
            'pieces_count' => (int) $this->pieces_count,
            'subtotal' => $canViewCost ? (int) $this->subtotal : null,
            'discount' => $canViewCost ? (int) $this->discount : null,
            'vat' => $canViewCost ? (int) $this->vat : null,
            'total' => $canViewCost ? (int) $this->total : null,
            'paid' => $canViewCost ? (int) $this->paid : null,
            'returned' => $canViewCost ? (int) $this->returned : null,
            'remaining' => $canViewCost ? $this->remaining() : null,
            'supplier_credit' => $canViewCost ? $this->supplierCredit() : null,
            'note' => $this->note,
            'posted_at' => $this->posted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier?->id,
                'name' => $this->supplier?->name,
                'vat_number' => $this->supplier?->vat_number,
                'phone' => $this->supplier?->phone,
                'payment_terms_days' => $this->supplier?->payment_terms_days,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'lines' => $this->whenLoaded('lines', function () use ($canViewCost) {
                return $this->lines->map(function ($line) use ($canViewCost): array {
                    $row = [
                        'id' => $line->id,
                        'product_id' => $line->product_id,
                        'product_name' => $line->product?->name,
                        'sku' => $line->product?->sku,
                        'qty' => (int) $line->qty,
                        'returned_qty' => (int) ($line->returned_qty ?? 0),
                        'returnable_qty' => max(0, (int) $line->qty - (int) ($line->returned_qty ?? 0)),
                    ];

                    if ($canViewCost) {
                        $row['unit_cost'] = (int) $line->unit_cost;
                        $row['discount'] = (int) $line->discount;
                        $row['vat'] = (int) $line->vat;
                        $row['line_total'] = (int) $line->line_total;
                    }

                    return $row;
                })->values()->all();
            }),
            'payments' => $this->whenLoaded('payments', function () use ($canViewCost) {
                return $this->payments->map(function ($payment) use ($canViewCost): array {
                    return [
                        'id' => $payment->id,
                        'amount' => $canViewCost ? (int) $payment->amount : null,
                        'method' => $payment->method?->value,
                        'reference' => $payment->reference,
                        'paid_at' => $payment->paid_at?->toIso8601String(),
                    ];
                })->values()->all();
            }),
            'returns' => $this->whenLoaded('returns', function () use ($canViewCost) {
                return $this->returns->map(fn ($purchaseReturn): array => [
                    'id' => $purchaseReturn->id,
                    'number' => $purchaseReturn->number,
                    'return_date' => $purchaseReturn->return_date?->toDateString(),
                    'pieces_count' => (int) $purchaseReturn->pieces_count,
                    'total' => $canViewCost ? (int) $purchaseReturn->total : null,
                    'refund_amount' => $canViewCost ? (int) $purchaseReturn->refund_amount : null,
                ])->values()->all();
            }),
        ];
    }

    private function canViewCost(Request $request): bool
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($user->role_id === null) {
            return true;
        }

        return $user->hasPermission('inventory.view_cost');
    }
}
