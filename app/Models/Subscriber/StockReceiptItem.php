<?php

namespace App\Models\Subscriber;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'stock_receipt_id',
    'product_id',
    'qty',
    'unit_cost',
    'line_total',
    'sort',
])]
class StockReceiptItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_cost' => 'integer',
            'line_total' => 'integer',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<StockReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StockReceipt::class, 'stock_receipt_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
