<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'number',
    'supplier_id',
    'branch_id',
    'supplier_invoice_no',
    'received_by',
    'received_at',
    'note',
    'items_count',
    'pieces_count',
    'total_cost',
])]
class StockReceipt extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'items_count' => 'integer',
            'pieces_count' => 'integer',
            'total_cost' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<StockReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockReceiptItem::class)->orderBy('sort')->orderBy('id');
    }
}
