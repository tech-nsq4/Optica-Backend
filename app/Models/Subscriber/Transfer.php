<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\TransferStatus;
use App\Models\User;
use Database\Factories\Subscriber\TransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subscriber_id',
    'number',
    'from_branch_id',
    'to_branch_id',
    'status',
    'created_by',
    'received_by',
    'sent_at',
    'received_at',
    'note',
])]
class Transfer extends Model
{
    /** @use HasFactory<TransferFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected static function newFactory(): TransferFactory
    {
        return TransferFactory::new();
    }

    public function itemsCount(): int
    {
        return $this->relationLoaded('items')
            ? $this->items->count()
            : $this->items()->count();
    }

    public function piecesCount(): int
    {
        return $this->relationLoaded('items')
            ? (int) $this->items->sum('qty')
            : (int) $this->items()->sum('qty');
    }

    public function receivedPiecesCount(): int
    {
        return $this->relationLoaded('items')
            ? (int) $this->items->sum(fn (TransferItem $item): int => (int) ($item->received_qty ?? 0))
            : (int) $this->items()->sum('received_qty');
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
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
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
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<TransferItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(TransferItem::class);
    }
}
