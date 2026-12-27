<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class PosCatalogService
{
    /**
     * @param  array{q?: string|null, category?: int|string|null, branch_id?: int|null}  $filters
     * @return Collection<int, Product>
     */
    public function searchProducts(User $user, array $filters): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : (int) ($user->workingBranchId() ?? 0);

        $query = Product::query()
            ->with(['brand', 'category'])
            ->where('subscriber_id', $subscriber->id)
            ->active()
            ->orderBy('name');

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function ($builder) use ($q): void {
                $builder->where('name', 'like', '%'.$q.'%')
                    ->orWhere('sku', 'like', '%'.$q.'%')
                    ->orWhere('barcode', 'like', '%'.$q.'%')
                    ->orWhereHas('brand', fn ($brandQuery) => $brandQuery->where('name', 'like', '%'.$q.'%'));
            });
        }

        if (filled($filters['category'] ?? null)) {
            $category = $filters['category'];
            if (is_numeric($category)) {
                $query->where('category_id', (int) $category);
            } else {
                $query->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('slug', (string) $category));
            }
        }

        $products = $query->limit(60)->get();

        if ($branchId > 0) {
            $stockByProduct = Stock::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('branch_id', $branchId)
                ->whereIn('product_id', $products->modelKeys())
                ->get()
                ->keyBy('product_id');

            $products->each(function (Product $product) use ($stockByProduct): void {
                $product->setAttribute('pos_branch_qty', (int) ($stockByProduct->get($product->id)?->qty ?? 0));
            });
        }

        return $products;
    }

    /**
     * @param  array{q?: string|null}  $filters
     * @return Collection<int, Customer>
     */
    public function searchCustomers(User $user, array $filters): Collection
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Customer::query()
            ->with(['currentInsurance.insurer'])
            ->where('subscriber_id', $subscriber->id)
            ->active()
            ->orderBy('name')
            ->limit(30);

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $phone = PhoneNormalizer::saudiMobile($q);

            $query->where(function ($builder) use ($q, $phone): void {
                $builder->where('name', 'like', '%'.$q.'%')
                    ->orWhere('national_id', 'like', '%'.$q.'%');

                if ($phone !== null) {
                    $builder->orWhere('phone', 'like', '%'.$phone.'%');
                }
            });
        }

        return $query->get();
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
