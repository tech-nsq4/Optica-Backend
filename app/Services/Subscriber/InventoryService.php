<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary: array<string, mixed>, branches: list<array<string, mixed>>, products: LengthAwarePaginator}
     */
    public function list(User $user, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $branches = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $query = Product::query()
            ->with(['category', 'brand', 'stock'])
            ->where('subscriber_id', $subscriber->id)
            ->whereNull('archived_at')
            ->where('is_active', true);

        if (filled($filters['q'] ?? null)) {
            $q = (string) $filters['q'];
            $query->where(function ($builder) use ($q): void {
                $builder->where('name', 'like', '%'.$q.'%')
                    ->orWhere('sku', 'like', '%'.$q.'%')
                    ->orWhere('barcode', 'like', '%'.$q.'%')
                    ->orWhereHas('brand', fn ($brandQuery) => $brandQuery->where('name', 'like', '%'.$q.'%'));
            });
        }

        if (filled($filters['category'] ?? null)) {
            $query->where('category_id', (int) $filters['category']);
        }

        if (filled($filters['brand'] ?? null)) {
            $query->where('brand_id', (int) $filters['brand']);
        }

        if ((bool) ($filters['low'] ?? false)) {
            $query->where('track_stock', true)
                ->whereHas('stock', function ($stockQuery): void {
                    $stockQuery->whereColumn('stock.qty', '<=', 'products.min_stock');
                });
        }

        $products = $query
            ->orderBy('name')
            ->paginate(perPage: (int) ($filters['per_page'] ?? 25));

        $summary = [
            'inventory_cost_value' => $this->inventoryCostValue($subscriber->id),
            'active_products' => Product::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereNull('archived_at')
                ->where('is_active', true)
                ->count(),
            'low_stock_products' => $this->lowStockCount($subscriber->id),
        ];

        return [
            'summary' => $summary,
            'branches' => $branches->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ])->all(),
            'products' => $products,
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function listBrands(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);

        return $subscriber->brands()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($brand): array => [
                'id' => $brand->id,
                'name' => $brand->name,
            ])
            ->all();
    }

    private function inventoryCostValue(int $subscriberId): int
    {
        return (int) Stock::query()
            ->where('subscriber_id', $subscriberId)
            ->selectRaw('COALESCE(SUM(qty * avg_cost), 0) as total')
            ->value('total');
    }

    private function lowStockCount(int $subscriberId): int
    {
        return (int) DB::table('products')
            ->join('stock', 'stock.product_id', '=', 'products.id')
            ->where('products.subscriber_id', $subscriberId)
            ->where('products.track_stock', true)
            ->whereNull('products.archived_at')
            ->where('products.is_active', true)
            ->whereColumn('stock.qty', '<=', 'products.min_stock')
            ->distinct('products.id')
            ->count('products.id');
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
