<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\PurchaseReturn;
use App\Models\Subscriber\PurchaseReturnLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseReturn
 */
class PurchaseReturnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewCost = $this->canViewCost($request);
        $amount = fn (int $value): ?int => $canViewCost ? $value : null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'return_date' => $this->return_date?->toDateString(),
            'purchase' => $this->whenLoaded('purchaseInvoice', fn () => [
                'id' => $this->purchaseInvoice?->id,
                'number' => $this->purchaseInvoice?->number,
                'supplier_invoice_no' => $this->purchaseInvoice?->supplier_invoice_no,
            ]),
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier?->id,
                'name' => $this->supplier?->name,
                'vat_number' => $this->supplier?->vat_number,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'pieces_count' => (int) $this->pieces_count,
            'subtotal' => $amount((int) $this->subtotal),
            'vat' => $amount((int) $this->vat),
            'total' => $amount((int) $this->total),
            'stock_cost' => $amount((int) $this->stock_cost),
            'refund_amount' => $amount((int) $this->refund_amount),
            'refund_method' => $this->refund_method?->value,
            'refund_reference' => $this->refund_reference,
            'reason' => $this->reason,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (PurchaseReturnLine $line): array => [
                'id' => $line->id,
                'purchase_line_id' => $line->purchase_line_id,
                'product_id' => $line->product_id,
                'product_name' => $line->product?->name,
                'sku' => $line->product?->sku,
                'qty' => (int) $line->qty,
                'net' => $amount((int) $line->net),
                'vat' => $amount((int) $line->vat),
                'avg_cost' => $amount((int) $line->avg_cost),
            ])->values()->all()),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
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
