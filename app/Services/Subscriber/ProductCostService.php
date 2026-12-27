<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\ProductCostAssignment;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Old items that entered stock without a cost: give them a cost and value the stock against capital.
 */
class ProductCostService
{
    private const TIMEZONE = 'Asia/Riyadh';

    private const RELATIONS = ['product', 'creator', 'canceller'];

    public function __construct(
        private AutoJournalService $autoJournalService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * Products holding stock without a cost, with the quantity per branch.
     *
     * @return list<array{product_id: int, sku: string, name: string, catalog_cost: int|null, qty: int, branches: list<array{branch_id: int, branch_name: string|null, qty: int}>}>
     */
    public function unknown(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        return DB::table('stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->where('s.subscriber_id', $subscriber->id)
            ->where('p.track_stock', true)
            ->where('s.qty', '>', 0)
            ->where(fn ($query) => $query->whereNull('s.avg_cost')->orWhere('s.avg_cost', '<=', 0))
            ->orderBy('p.sku')
            ->orderBy('s.branch_id')
            ->get(['p.id as product_id', 'p.sku', 'p.name', 'p.cost', 's.branch_id', 'b.name as branch_name', 's.qty'])
            ->groupBy('product_id')
            ->map(fn (Collection $rows): array => [
                'product_id' => (int) $rows->first()->product_id,
                'sku' => (string) $rows->first()->sku,
                'name' => (string) $rows->first()->name,
                'catalog_cost' => $rows->first()->cost !== null && (int) $rows->first()->cost > 0 ? (int) $rows->first()->cost : null,
                'qty' => (int) $rows->sum('qty'),
                'branches' => $rows->map(fn (object $row): array => [
                    'branch_id' => (int) $row->branch_id,
                    'branch_name' => $row->branch_name,
                    'qty' => (int) $row->qty,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, ProductCostAssignment>
     */
    public function index(User $user, ?int $productId = null): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        return ProductCostAssignment::query()
            ->with(self::RELATIONS)
            ->where('subscriber_id', $subscriber->id)
            ->when($productId !== null, fn ($query) => $query->where('product_id', $productId))
            ->orderByDesc('id')
            ->get();
    }

    public function assign(User $user, Product $product, int $unitCost, ?string $notes): ProductCostAssignment
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);
        $this->assertOwnsProduct($subscriber, $product);
        $this->assertPostable($subscriber->id, Carbon::now(self::TIMEZONE)->toDateString(), 'unit_cost');

        $assignment = DB::transaction(function () use ($user, $subscriber, $product, $unitCost, $notes): ProductCostAssignment {
            $product = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            $stocks = Stock::query()
                ->where('product_id', $product->id)
                ->where('qty', '>', 0)
                ->where(fn ($query) => $query->whereNull('avg_cost')->orWhere('avg_cost', '<=', 0))
                ->orderBy('branch_id')
                ->lockForUpdate()
                ->get();

            if ($stocks->isEmpty()) {
                throw ValidationException::withMessages([
                    'product' => ['This product has no stock without a cost.'],
                ]);
            }

            $branches = $stocks->map(fn (Stock $stock): array => [
                'branch_id' => (int) $stock->branch_id,
                'qty' => (int) $stock->qty,
                'value' => (int) $stock->qty * $unitCost,
            ])->values()->all();

            $assignment = ProductCostAssignment::query()->create([
                'subscriber_id' => $subscriber->id,
                'product_id' => $product->id,
                'unit_cost' => $unitCost,
                'previous_cost' => $product->cost,
                'qty' => (int) array_sum(array_column($branches, 'qty')),
                'value' => (int) array_sum(array_column($branches, 'value')),
                'branches' => $branches,
                'last_movement_id' => StockMovement::query()->where('product_id', $product->id)->max('id'),
                'notes' => $notes,
                'created_by' => $user->id,
            ]);

            foreach ($stocks as $stock) {
                $stock->forceFill(['avg_cost' => $unitCost])->save();
            }

            if ($product->cost === null || (int) $product->cost <= 0) {
                $product->forceFill(['cost' => $unitCost])->save();
            }

            foreach ($branches as $branch) {
                $this->autoJournalService->post(
                    $subscriber->id,
                    $branch['branch_id'],
                    Carbon::now(self::TIMEZONE),
                    AutoJournalService::SOURCE_COST_ASSIGNMENT,
                    (int) $assignment->id,
                    'تكلفة مخزون قديم للصنف '.$product->sku,
                    [
                        ['account' => LedgerAccountRole::Inventory, 'debit' => $branch['value'], 'description' => $branch['qty'].' × '.$this->sar($unitCost)],
                        ['account' => LedgerAccountRole::Capital, 'credit' => $branch['value'], 'description' => 'تكلفة أصناف قديمة'],
                    ],
                    $user->id,
                );
            }

            return $assignment;
        });

        return $assignment->load(self::RELATIONS);
    }

    public function cancel(User $user, ProductCostAssignment $assignment, ?string $reason): ProductCostAssignment
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        if ((int) $assignment->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if ($assignment->isCancelled()) {
            throw ValidationException::withMessages([
                'assignment' => ['This cost assignment is already cancelled.'],
            ]);
        }

        $this->assertPostable($subscriber->id, Carbon::now(self::TIMEZONE)->toDateString(), 'assignment');

        DB::transaction(function () use ($user, $subscriber, $assignment, $reason): void {
            $product = Product::query()->whereKey($assignment->product_id)->lockForUpdate()->firstOrFail();

            $movedSince = StockMovement::query()
                ->where('product_id', $product->id)
                ->when($assignment->last_movement_id !== null, fn ($query) => $query->where('id', '>', $assignment->last_movement_id))
                ->exists();

            if ($movedSince) {
                throw ValidationException::withMessages([
                    'assignment' => ['The stock of this product moved after the cost was set, so it cannot be cancelled.'],
                ]);
            }

            Stock::query()
                ->where('product_id', $product->id)
                ->whereIn('branch_id', array_column($assignment->branches, 'branch_id'))
                ->lockForUpdate()
                ->get()
                ->each(fn (Stock $stock) => $stock->forceFill(['avg_cost' => 0])->save());

            if ((int) $product->cost === (int) $assignment->unit_cost) {
                $product->forceFill(['cost' => $assignment->previous_cost])->save();
            }

            $assignment->forceFill([
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ])->save();

            $this->autoJournalService->reverse($subscriber->id, AutoJournalService::SOURCE_COST_ASSIGNMENT, (int) $assignment->id, $user->id, $reason);
        });

        return $assignment->refresh()->load(self::RELATIONS);
    }

    private function assertPostable(int $subscriberId, string $date, string $field): void
    {
        $lockedUntil = AccountingPeriodLock::query()->where('subscriber_id', $subscriberId)->value('locked_until');
        if ($lockedUntil !== null && $date <= Carbon::parse($lockedUntil)->toDateString()) {
            throw ValidationException::withMessages([
                $field => ['Accounting period is locked until '.Carbon::parse($lockedUntil)->toDateString().'.'],
            ]);
        }

        $this->fiscalYearGuard->assertOpen($subscriberId, $date, $field);
    }

    private function assertOwnsProduct(Subscriber $subscriber, Product $product): void
    {
        if ((int) $product->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $product->track_stock) {
            throw ValidationException::withMessages([
                'product' => ['This product does not track stock.'],
            ]);
        }
    }

    private function assertAllBranches(User $user): void
    {
        if (! $user->hasAllBranchAccess()) {
            abort(403, 'Setting the cost of old items requires access to all branches.');
        }
    }

    private function sar(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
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
