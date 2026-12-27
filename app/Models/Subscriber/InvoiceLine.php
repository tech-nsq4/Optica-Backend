<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\VatCategory;
use Database\Factories\Subscriber\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id',
    'product_id',
    'original_invoice_line_id',
    'sku',
    'name',
    'qty',
    'unit_price',
    'unit_cost',
    'discount',
    'taxable',
    'vat_category',
    'vat_rate',
    'vat',
    'total',
    'sort',
    'restocked',
])]
class InvoiceLine extends Model
{
    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price' => 'integer',
            'unit_cost' => 'integer',
            'discount' => 'integer',
            'taxable' => 'integer',
            'vat_category' => VatCategory::class,
            'vat_rate' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'sort' => 'integer',
            'restocked' => 'boolean',
        ];
    }

    protected static function newFactory(): InvoiceLineFactory
    {
        return InvoiceLineFactory::new();
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<InvoiceLine, $this>
     */
    public function originalLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class, 'original_invoice_line_id');
    }
}
