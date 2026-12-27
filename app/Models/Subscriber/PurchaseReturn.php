<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\SupplierPaymentMethod;
use App\Models\User;
use Database\Factories\Subscriber\PurchaseReturnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Goods sent back to the supplier of a posted purchase invoice; stock leaves at its average cost.
 */
#[Fillable([
    'subscriber_id',
    'branch_id',
    'purchase_invoice_id',
    'supplier_id',
    'number',
    'return_date',
    'subtotal',
    'vat',
    'total',
    'stock_cost',
    'refund_amount',
    'refund_method',
    'refund_reference',
    'pieces_count',
    'reason',
    'created_by',
])]
class PurchaseReturn extends Model
{
    /** @use HasFactory<PurchaseReturnFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'subtotal' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'stock_cost' => 'integer',
            'refund_amount' => 'integer',
            'refund_method' => SupplierPaymentMethod::class,
            'pieces_count' => 'integer',
        ];
    }

    protected static function newFactory(): PurchaseReturnFactory
    {
        return PurchaseReturnFactory::new();
    }

    /**
     * @return BelongsTo<PurchaseInvoice, $this>
     */
    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class);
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PurchaseReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class)->orderBy('id');
    }
}
