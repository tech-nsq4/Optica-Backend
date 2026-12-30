<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Category;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(
        private StockService $stockService,
        private CategoryService $categoryService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Product::query()
            ->with(['category', 'brand', 'stock'])
            ->where('subscriber_id', $subscriber->id)
            ->whereNull('archived_at')
            ->where('is_active', true)
            ->orderBy('name');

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

        return $query->paginate(perPage: (int) ($filters['per_page'] ?? 100));
    }

    public function show(User $user, Product $product): Product
    {
        $this->assertOwnsProduct($user, $product);

        return $product->load(['category', 'brand', 'stock.branch', 'stockMovements']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Product
    {
        $subscriber = $this->subscriberOrFail($user);
        $category = $this->categoryService->findForSubscriber($subscriber, (int) $data['category_id']);

        $trackStock = ! $category->track_stock_default
            ? false
            : (bool) ($data['track_stock'] ?? ! (bool) ($data['made_to_order'] ?? false));

        if ((bool) ($data['made_to_order'] ?? false) || ! $category->track_stock_default) {
            $trackStock = false;
        }

        return DB::transaction(function () use ($user, $subscriber, $data, $category, $trackStock): Product {
            $brandId = $this->resolveBrandId($subscriber, $category, $data);

            $product = Product::query()->create([
                'subscriber_id' => $subscriber->id,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => filled($data['barcode'] ?? null) ? (string) $data['barcode'] : null,
                'category_id' => $category->id,
                'brand_id' => $brandId,
                'name' => $data['name'],
                'attributes' => $data['attributes'] ?? null,
                'cost' => isset($data['cost']) ? (int) $data['cost'] : null,
                'price' => (int) $data['price'],
                'vat_category' => VatCategory::from((string) ($data['vat_category'] ?? VatCategory::Standard->value)),
                'track_stock' => $trackStock,
                'made_to_order' => (bool) ($data['made_to_order'] ?? false),
                'min_stock' => (int) ($data['min_stock'] ?? 0),
                'is_active' => true,
            ]);

            $openingStock = $data['opening_stock'] ?? [];

            if ($trackStock && is_array($openingStock)) {
                foreach ($openingStock as $row) {
                    $branchId = (int) ($row['branch_id'] ?? 0);
                    $qty = (int) ($row['qty'] ?? 0);

                    if ($qty <= 0) {
                        continue;
                    }

                    $this->assertBranchBelongs($subscriber, $branchId);
                    $this->accountingPeriodGuard->assertTodayOpen($subscriber->id);

                    $this->stockService->move(
                        product: $product,
                        branchId: $branchId,
                        qtyDelta: $qty,
                        type: StockMovementType::Opening,
                        userId: $user->id,
                        unitCost: $product->cost,
                        referenceType: 'product',
                        referenceId: $product->id,
                    );

                    $this->postStockAgainstCapital($product, $branchId, $qty * (int) $product->cost, 'مخزون افتتاحي للصنف '.$product->sku, $user);
                }
            }

            return $product->load(['category', 'brand', 'stock.branch', 'stockMovements']);
        });
    }

    /**
     * Add stock for an existing product (receipt movement — never edits qty directly).
     *
     * @param  array{branch_id: int, qty: int, unit_cost?: int|null}  $data
     */
    public function addStock(User $user, Product $product, array $data): Product
    {
        $this->assertOwnsProduct($user, $product);
        $subscriber = $this->subscriberOrFail($user);

        if (! $product->track_stock) {
            throw ValidationException::withMessages([
                'product' => ['This product does not track stock.'],
            ]);
        }

        $branchId = (int) $data['branch_id'];
        $qty = (int) $data['qty'];
        $unitCost = array_key_exists('unit_cost', $data) && $data['unit_cost'] !== null
            ? (int) $data['unit_cost']
            : $product->cost;

        if ($unitCost === null) {
            throw ValidationException::withMessages([
                'unit_cost' => ['Unit cost is required when the product has no catalog cost.'],
            ]);
        }

        $this->assertBranchBelongs($subscriber, $branchId, 'branch_id');
        $this->stockService->assertCostKnown($product, [$branchId], 'unit_cost');
        $this->accountingPeriodGuard->assertTodayOpen($subscriber->id);

        DB::transaction(function () use ($user, $product, $branchId, $qty, $unitCost): void {
            $this->stockService->move(
                product: $product,
                branchId: $branchId,
                qtyDelta: $qty,
                type: StockMovementType::Receipt,
                userId: $user->id,
                unitCost: $unitCost,
                referenceType: 'product',
                referenceId: $product->id,
            );

            $this->postStockAgainstCapital($product, $branchId, $qty * $unitCost, 'توريد سريع للصنف '.$product->sku, $user);
        });

        return $product->fresh(['category', 'brand', 'stock.branch', 'stockMovements']) ?? $product;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Product $product, array $data): Product
    {
        $this->assertOwnsProduct($user, $product);

        if (
            isset($data['price'])
            && (int) $data['price'] !== (int) $product->price
            && $user->role_id !== null
            && ! $user->hasPermission('inventory.price')
        ) {
            throw ValidationException::withMessages([
                'price' => ['You do not have permission to change selling prices.'],
            ]);
        }

        return DB::transaction(function () use ($product, $data): Product {
            $category = $product->category;

            if (isset($data['category_id']) && (int) $data['category_id'] !== (int) $product->category_id) {
                if ($product->categoryIsLocked()) {
                    throw ValidationException::withMessages([
                        'category_id' => ['Category is locked after the first stock movement.'],
                    ]);
                }

                $category = $this->categoryService->findForSubscriber($product->subscriber, (int) $data['category_id']);
            }

            $brandId = array_key_exists('brand_id', $data) || array_key_exists('brand_name', $data)
                ? $this->resolveBrandId($product->subscriber, $category, $data)
                : $product->brand_id;

            if (! $category->requires_brand) {
                $brandId = null;
            }

            $trackStock = $product->track_stock;
            if (array_key_exists('track_stock', $data) || array_key_exists('made_to_order', $data) || isset($data['category_id'])) {
                $madeToOrder = array_key_exists('made_to_order', $data)
                    ? (bool) $data['made_to_order']
                    : $product->made_to_order;

                $trackStock = ! $category->track_stock_default
                    ? false
                    : (array_key_exists('track_stock', $data) ? (bool) $data['track_stock'] : ! $madeToOrder);

                if ($madeToOrder || ! $category->track_stock_default) {
                    $trackStock = false;
                }
            }

            $product->fill([
                'sku' => isset($data['sku']) ? strtoupper(trim((string) $data['sku'])) : $product->sku,
                'barcode' => array_key_exists('barcode', $data)
                    ? (filled($data['barcode']) ? (string) $data['barcode'] : null)
                    : $product->barcode,
                'category_id' => $category->id,
                'brand_id' => $brandId,
                'name' => $data['name'] ?? $product->name,
                'attributes' => array_key_exists('attributes', $data) ? $data['attributes'] : $product->attributes,
                'cost' => array_key_exists('cost', $data) ? ($data['cost'] !== null ? (int) $data['cost'] : null) : $product->cost,
                'price' => isset($data['price']) ? (int) $data['price'] : $product->price,
                'vat_category' => isset($data['vat_category'])
                    ? VatCategory::from((string) $data['vat_category'])
                    : $product->vat_category,
                'track_stock' => $trackStock,
                'made_to_order' => array_key_exists('made_to_order', $data)
                    ? (bool) $data['made_to_order']
                    : $product->made_to_order,
                'min_stock' => isset($data['min_stock']) ? (int) $data['min_stock'] : $product->min_stock,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $product->is_active,
            ])->save();

            return $product->fresh(['category', 'brand', 'stock.branch', 'stockMovements']) ?? $product;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveBrandId(Subscriber $subscriber, Category $category, array $data): ?int
    {
        if (! $category->requires_brand) {
            return null;
        }

        if (filled($data['brand_id'] ?? null)) {
            $brand = Brand::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereKey((int) $data['brand_id'])
                ->first();

            if ($brand === null) {
                throw ValidationException::withMessages([
                    'brand_id' => ['The selected brand is invalid.'],
                ]);
            }

            return $brand->id;
        }

        $brandName = trim((string) ($data['brand_name'] ?? ''));

        if ($brandName === '') {
            throw ValidationException::withMessages([
                'brand_id' => ['A brand is required for this category.'],
            ]);
        }

        $brand = Brand::query()->firstOrCreate(
            [
                'subscriber_id' => $subscriber->id,
                'name' => $brandName,
            ],
            [
                'is_active' => true,
            ],
        );

        return $brand->id;
    }

    private function postStockAgainstCapital(Product $product, int $branchId, int $value, string $notes, User $user): void
    {
        $movementId = (int) StockMovement::query()
            ->where('product_id', $product->id)
            ->where('branch_id', $branchId)
            ->where('reference_type', 'product')
            ->where('reference_id', $product->id)
            ->latest('id')
            ->value('id');

        $this->journalPostingService->postStockAddedAgainstCapital(
            subscriberId: (int) $product->subscriber_id,
            branchId: $branchId,
            sourceType: AutoJournalService::SOURCE_STOCK_MOVEMENT,
            sourceId: $movementId,
            notes: $notes,
            value: $value,
            userId: $user->id,
        );
    }

    private function assertBranchBelongs(Subscriber $subscriber, int $branchId, string $errorKey = 'opening_stock'): void
    {
        $exists = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                $errorKey => ['The selected branch is invalid.'],
            ]);
        }
    }

    private function assertOwnsProduct(User $user, Product $product): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $product->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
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
