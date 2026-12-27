<?php

namespace App\Models\Subscriber;

use App\Models\User;
use Database\Factories\Subscriber\ProductCostAssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cost given to old stock that entered without a cost, valued against capital.
 *
 * @property list<array{branch_id: int, qty: int, value: int}> $branches
 */
#[Fillable([
    'subscriber_id',
    'product_id',
    'unit_cost',
    'previous_cost',
    'qty',
    'value',
    'branches',
    'last_movement_id',
    'notes',
    'created_by',
    'cancelled_at',
    'cancelled_by',
    'cancel_reason',
])]
class ProductCostAssignment extends Model
{
    /** @use HasFactory<ProductCostAssignmentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_cost' => 'integer',
            'previous_cost' => 'integer',
            'qty' => 'integer',
            'value' => 'integer',
            'branches' => 'array',
            'last_movement_id' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ProductCostAssignmentFactory
    {
        return ProductCostAssignmentFactory::new();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
