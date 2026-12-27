<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\Transfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transfer
 */
class TransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->labelAr(),
            'from_branch' => $this->whenLoaded('fromBranch', fn (): ?array => $this->fromBranch === null ? null : [
                'id' => $this->fromBranch->id,
                'code' => $this->fromBranch->code,
                'name' => $this->fromBranch->name,
            ]),
            'to_branch' => $this->whenLoaded('toBranch', fn (): ?array => $this->toBranch === null ? null : [
                'id' => $this->toBranch->id,
                'code' => $this->toBranch->code,
                'name' => $this->toBranch->name,
            ]),
            'items_count' => $this->whenLoaded('items', fn (): int => $this->itemsCount()),
            'pieces_count' => $this->whenLoaded('items', fn (): int => $this->piecesCount()),
            'received_pieces_count' => $this->whenLoaded('items', fn (): int => $this->receivedPiecesCount()),
            'note' => $this->note,
            'creator' => $this->whenLoaded('creator', fn (): ?array => $this->creator === null ? null : [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'receiver' => $this->whenLoaded('receiver', fn (): ?array => $this->receiver === null ? null : [
                'id' => $this->receiver->id,
                'name' => $this->receiver->name,
            ]),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product' => $item->relationLoaded('product') && $item->product !== null
                    ? [
                        'id' => $item->product->id,
                        'sku' => $item->product->sku,
                        'name' => $item->product->name,
                    ]
                    : null,
                'qty' => (int) $item->qty,
                'received_qty' => $item->received_qty !== null ? (int) $item->received_qty : null,
            ])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
