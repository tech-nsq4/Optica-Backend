<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\PurchasePriceMode;
use App\Models\User;
use Database\Factories\Subscriber\PurchaseInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'number',
    'supplier_id',
    'supplier_invoice_no',
    'invoice_date',
    'due_date',
    'status',
    'price_mode',
    'tax_rate',
    'subtotal',
    'discount',
    'vat',
    'total',
    'paid',
    'returned',
    'items_count',
    'pieces_count',
    'note',
    'attachment_path',
    'created_by',
    'posted_by',
    'posted_at',
])]
class PurchaseInvoice extends Model
{
    /** @use HasFactory<PurchaseInvoiceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'status' => PurchaseInvoiceStatus::class,
            'price_mode' => PurchasePriceMode::class,
            'tax_rate' => 'decimal:2',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'paid' => 'integer',
            'returned' => 'integer',
            'items_count' => 'integer',
            'pieces_count' => 'integer',
            'posted_at' => 'datetime',
        ];
    }

    protected static function newFactory(): PurchaseInvoiceFactory
    {
        return PurchaseInvoiceFactory::new();
    }

    public function remaining(): int
    {
        return max(0, (int) $this->total - (int) $this->returned - (int) $this->paid);
    }

    /**
     * What the supplier owes back when returns leave the invoice paid beyond its net total.
     */
    public function supplierCredit(): int
    {
        return max(0, (int) $this->paid - ((int) $this->total - (int) $this->returned));
    }

    public function paymentFilterStatus(): string
    {
        if ($this->status === PurchaseInvoiceStatus::Draft) {
            return 'draft';
        }

        if ($this->status !== PurchaseInvoiceStatus::Posted) {
            return $this->status->value;
        }

        $remaining = $this->remaining();

        if ($remaining <= 0) {
            return 'paid';
        }

        if ((int) $this->paid > 0) {
            return 'partial';
        }

        return 'unpaid';
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * @return HasMany<PurchaseLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<SupplierPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<PurchaseReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class)->orderByDesc('return_date')->orderByDesc('id');
    }
}
