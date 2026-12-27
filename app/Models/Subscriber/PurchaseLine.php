<?php

namespace App\Models\Subscriber;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'purchase_invoice_id',
    'product_id',
    'qty',
    'unit_cost',
    'discount',
    'vat',
    'line_total',
    'sort',
])]
class PurchaseLine extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_cost' => 'integer',
            'discount' => 'integer',
            'vat' => 'integer',
            'line_total' => 'integer',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PurchaseInvoice, $this>
     */
    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<PurchaseReturnLine, $this>
     */
    public function returnLines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class);
    }
}
