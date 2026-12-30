<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceSubtype;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\ReturnReason;
use App\Enums\Subscriber\ZatcaDocumentStatus;
use App\Models\User;
use Database\Factories\Subscriber\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'uuid',
    'subscriber_id',
    'branch_id',
    'customer_id',
    'original_invoice_id',
    'number',
    'type',
    'subtype',
    'idempotency_key',
    'gross',
    'discount',
    'taxable',
    'vat',
    'total',
    'insurance_share',
    'paid',
    'payment_status',
    'return_reason',
    'return_note',
    'seller_snapshot',
    'buyer_snapshot',
    'zatca_status',
    'issued_at',
    'cashier_id',
    'salesperson_id',
    'commission_rate',
    'commission_amount',
])]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'subtype' => InvoiceSubtype::class,
            'gross' => 'integer',
            'discount' => 'integer',
            'taxable' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'insurance_share' => 'integer',
            'paid' => 'integer',
            'payment_status' => InvoicePaymentStatus::class,
            'return_reason' => ReturnReason::class,
            'seller_snapshot' => 'array',
            'buyer_snapshot' => 'array',
            'zatca_status' => ZatcaDocumentStatus::class,
            'issued_at' => 'datetime',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'integer',
        ];
    }

    protected static function newFactory(): InvoiceFactory
    {
        return InvoiceFactory::new();
    }

    public function balanceDue(): int
    {
        return max(0, (int) $this->total - (int) $this->insurance_share - (int) $this->paid);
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
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Order, $this>
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    /**
     * @return HasMany<Claim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'original_invoice_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class, 'original_invoice_id');
    }
}
