<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * Apply a stock quantity change through stock_movements only.
     *
     * @throws ValidationException
     */
    public function move(
        Product $product,
        int $branchId,
        int $qtyDelta,
        StockMovementType $type,
        ?int $userId = null,
        ?int $unitCost = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
    ): Stock {
        if (! $product->track_stock) {
            throw ValidationException::withMessages([
                'product' => ['This product does not track stock.'],
            ]);
        }

        if ($qtyDelta === 0) {
            throw ValidationException::withMessages([
                'qty' => ['Stock movement quantity cannot be zero.'],
            ]);
        }

        return DB::transaction(function () use ($product, $branchId, $qtyDelta, $type, $userId, $unitCost, $referenceType, $referenceId): Stock {
            /** @var Stock $stock */
            $stock = Stock::query()->firstOrCreate(
                [
                    'branch_id' => $branchId,
                    'product_id' => $product->id,
                ],
                [
                    'subscriber_id' => $product->subscriber_id,
                    'qty' => 0,
                    'avg_cost' => 0,
                ],
            );

            $locked = Stock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $newQty = $locked->qty + $qtyDelta;

            if ($newQty < 0) {
                throw ValidationException::withMessages([
                    'qty' => ['Insufficient stock for this movement.'],
                ]);
            }

            $avgCost = $locked->avg_cost;

            if ($qtyDelta > 0 && $unitCost !== null) {
                $existingValue = $locked->qty * $locked->avg_cost;
                $incomingValue = $qtyDelta * $unitCost;
                $avgCost = $newQty > 0
                    ? (int) round(($existingValue + $incomingValue) / $newQty)
                    : 0;
            }

            $locked->forceFill([
                'qty' => $newQty,
                'avg_cost' => $avgCost,
            ])->save();

            StockMovement::query()->create([
                'subscriber_id' => $product->subscriber_id,
                'branch_id' => $branchId,
                'product_id' => $product->id,
                'qty' => $qtyDelta,
                'type' => $type,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'unit_cost' => $unitCost,
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Old stock that entered without a cost must be valued first, otherwise a new cost averages against zero.
     *
     * @param  list<int>  $branchIds
     *
     * @throws ValidationException
     */
    public function assertCostKnown(Product $product, array $branchIds, string $errorKey): void
    {
        if (! $product->track_stock || $branchIds === []) {
            return;
        }

        $hasUnknownCost = Stock::query()
            ->where('product_id', $product->id)
            ->whereIn('branch_id', $branchIds)
            ->where('qty', '>', 0)
            ->where(fn ($query) => $query->whereNull('avg_cost')->orWhere('avg_cost', '<=', 0))
            ->exists();

        if ($hasUnknownCost) {
            throw ValidationException::withMessages([
                $errorKey => ['Set the cost of the old stock of '.$product->sku.' first.'],
            ]);
        }
    }
}
