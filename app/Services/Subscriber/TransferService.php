<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\TransferStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\StockMovement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Transfer;
use App\Models\Subscriber\TransferItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferService
{
    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @param  array{
     *     box?: string|null,
     *     status?: string|null,
     *     branch_id?: int|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, Transfer>,
     *     counts: array{all: int, incoming: int, outgoing: int}
     * }
     */
    public function list(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Transfer::query()
            ->with(['fromBranch', 'toBranch', 'creator', 'items.product'])
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('sent_at')
            ->orderByDesc('id');

        $this->applyVisibility($query, $user);
        $branchId = filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null;
        $this->applyBoxFilter($query, $user, $filters['box'] ?? null, $branchId);
        $this->applyFilters($query, $filters);

        /** @var LengthAwarePaginator<int, Transfer> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25));

        return [
            'paginator' => $paginator,
            'counts' => $this->boxCounts($subscriber, $user, $branchId),
        ];
    }

    /**
     * Every active branch of the shop, since goods may be sent to a branch the sender cannot see.
     *
     * @return Collection<int, Branch>
     */
    public function branches(User $user): Collection
    {
        return Branch::query()
            ->where('subscriber_id', $this->subscriberOrFail($user)->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'code', 'name']);
    }

    /**
     * @param  array{
     *     from_branch_id?: int|null,
     *     to_branch_id: int,
     *     note?: string|null,
     *     items: list<array{product_id: int, qty: int}>
     * }  $data
     */
    public function create(User $user, array $data): Transfer
    {
        $subscriber = $this->subscriberOrFail($user);
        $fromBranchId = (int) ($data['from_branch_id'] ?? $user->workingBranchId());
        $toBranchId = (int) $data['to_branch_id'];

        if ($fromBranchId <= 0) {
            throw ValidationException::withMessages([
                'from_branch_id' => ['From branch is required.'],
            ]);
        }

        if ($fromBranchId === $toBranchId) {
            throw ValidationException::withMessages([
                'to_branch_id' => ['Destination branch must be different from source.'],
            ]);
        }

        $this->assertBranchUsable($subscriber, $fromBranchId, 'from_branch_id');
        $this->assertBranchUsable($subscriber, $toBranchId, 'to_branch_id');
        $this->assertCanSendFrom($user, $fromBranchId);
        $this->accountingPeriodGuard->assertTodayOpen($subscriber->id);

        $items = array_values($data['items']);
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => ['Add at least one product to transfer.'],
            ]);
        }

        return DB::transaction(function () use ($user, $subscriber, $fromBranchId, $toBranchId, $items, $data): Transfer {
            $number = $this->sequenceService->nextSubscriberNumber($subscriber->id, SequenceType::Transfer, $this->sequenceService->formatTransferNumber(...), Transfer::class);

            $transfer = Transfer::query()->create([
                'subscriber_id' => $subscriber->id,
                'number' => $number,
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $toBranchId,
                'status' => TransferStatus::InTransit,
                'created_by' => $user->id,
                'sent_at' => now(),
                'note' => filled($data['note'] ?? null) ? (string) $data['note'] : null,
            ]);

            $seen = [];
            foreach ($items as $index => $row) {
                $productId = (int) $row['product_id'];
                $qty = (int) $row['qty'];

                if (isset($seen[$productId])) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['Duplicate product in transfer lines.'],
                    ]);
                }
                $seen[$productId] = true;

                if ($qty < 1) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty" => ['Quantity must be at least 1.'],
                    ]);
                }

                $product = $this->productOrFail($subscriber, $productId);
                if (! $product->track_stock) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => ['This product does not track stock.'],
                    ]);
                }

                $this->stockService->assertCostKnown($product, [$fromBranchId, $toBranchId], "items.{$index}.product_id");

                TransferItem::query()->create([
                    'transfer_id' => $transfer->id,
                    'product_id' => $product->id,
                    'qty' => $qty,
                ]);

                $this->stockService->move(
                    product: $product,
                    branchId: $fromBranchId,
                    qtyDelta: -$qty,
                    type: StockMovementType::TransferOut,
                    userId: $user->id,
                    unitCost: $this->branchUnitCost($product, $fromBranchId),
                    referenceType: 'transfer',
                    referenceId: $transfer->id,
                );
            }

            $this->journalPostingService->postTransferSent($transfer, $user->id);

            return $this->findForSubscriber($user, $transfer->fresh());
        });
    }

    /**
     * @param  array{items: list<array{product_id: int, received_qty: int}>}  $data
     */
    public function receive(User $user, Transfer $transfer, array $data): Transfer
    {
        $transfer = $this->findForSubscriber($user, $transfer);
        $this->assertCanReceive($user, $transfer);

        if (! $transfer->status->isOpen()) {
            throw ValidationException::withMessages([
                'transfer' => ['Only in-transit transfers can be received.'],
            ]);
        }

        $this->accountingPeriodGuard->assertTodayOpen((int) $transfer->subscriber_id);

        $receivedMap = [];
        foreach ($data['items'] as $index => $row) {
            $productId = (int) $row['product_id'];
            $receivedQty = (int) $row['received_qty'];
            if ($receivedQty < 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.received_qty" => ['Received quantity cannot be negative.'],
                ]);
            }
            $receivedMap[$productId] = $receivedQty;
        }

        return DB::transaction(function () use ($user, $transfer, $receivedMap): Transfer {
            /** @var Transfer $locked */
            $locked = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $locked->load(['items.product']);

            if (! $locked->status->isOpen()) {
                throw ValidationException::withMessages([
                    'transfer' => ['Only in-transit transfers can be received.'],
                ]);
            }

            $hasDiscrepancy = false;

            foreach ($locked->items as $item) {
                if (! array_key_exists($item->product_id, $receivedMap)) {
                    throw ValidationException::withMessages([
                        'items' => ['Received quantities must cover all transfer lines.'],
                    ]);
                }

                $receivedQty = $receivedMap[$item->product_id];
                if ($receivedQty > (int) $item->qty) {
                    throw ValidationException::withMessages([
                        'items' => ["Received qty cannot exceed sent qty for product {$item->product_id}."],
                    ]);
                }

                if ($receivedQty < (int) $item->qty) {
                    $hasDiscrepancy = true;
                }

                $item->forceFill(['received_qty' => $receivedQty])->save();

                if ($receivedQty > 0) {
                    /** @var Product $product */
                    $product = $item->product;

                    $this->stockService->move(
                        product: $product,
                        branchId: (int) $locked->to_branch_id,
                        qtyDelta: $receivedQty,
                        type: StockMovementType::TransferIn,
                        userId: $user->id,
                        unitCost: $this->sentUnitCost($locked, $product),
                        referenceType: 'transfer',
                        referenceId: $locked->id,
                    );
                }
            }

            $locked->forceFill([
                'status' => $hasDiscrepancy ? TransferStatus::Discrepancy : TransferStatus::Received,
                'received_by' => $user->id,
                'received_at' => now(),
            ])->save();

            $this->journalPostingService->postTransferSettled($locked, (int) $locked->to_branch_id, false, $user->id);

            return $this->findForSubscriber($user, $locked->fresh());
        });
    }

    public function cancel(User $user, Transfer $transfer): Transfer
    {
        $transfer = $this->findForSubscriber($user, $transfer);

        if (! $transfer->status->isOpen()) {
            throw ValidationException::withMessages([
                'transfer' => ['Only in-transit transfers can be cancelled.'],
            ]);
        }

        $this->assertCanSendFrom($user, (int) $transfer->from_branch_id);
        $this->accountingPeriodGuard->assertTodayOpen((int) $transfer->subscriber_id);

        return DB::transaction(function () use ($user, $transfer): Transfer {
            /** @var Transfer $locked */
            $locked = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $locked->load(['items.product']);

            if (! $locked->status->isOpen()) {
                throw ValidationException::withMessages([
                    'transfer' => ['Only in-transit transfers can be cancelled.'],
                ]);
            }

            foreach ($locked->items as $item) {
                /** @var Product $product */
                $product = $item->product;
                $this->stockService->move(
                    product: $product,
                    branchId: (int) $locked->from_branch_id,
                    qtyDelta: (int) $item->qty,
                    type: StockMovementType::TransferIn,
                    userId: $user->id,
                    unitCost: $this->sentUnitCost($locked, $product),
                    referenceType: 'transfer',
                    referenceId: $locked->id,
                );
            }

            $locked->forceFill([
                'status' => TransferStatus::Cancelled,
            ])->save();

            $this->journalPostingService->postTransferSettled($locked, (int) $locked->from_branch_id, true, $user->id);

            return $this->findForSubscriber($user, $locked->fresh());
        });
    }

    public function findForSubscriber(User $user, Transfer $transfer): Transfer
    {
        $this->assertOwns($user, $transfer);

        return $transfer->load(['fromBranch', 'toBranch', 'creator', 'receiver', 'items.product']);
    }

    /**
     * @return array{all: int, incoming: int, outgoing: int}
     */
    private function boxCounts(Subscriber $subscriber, User $user, ?int $branchId): array
    {
        $base = Transfer::query()->where('subscriber_id', $subscriber->id);
        $this->applyVisibility($base, $user);
        $this->applyFilters($base, ['branch_id' => $branchId]);

        $all = (clone $base)->count();

        $incoming = (clone $base)->where(function (Builder $query) use ($user, $branchId): void {
            $this->applyIncomingScope($query, $user, $branchId);
        })->where('status', TransferStatus::InTransit->value)->count();

        $outgoing = (clone $base)->where(function (Builder $query) use ($user, $branchId): void {
            $this->applyOutgoingScope($query, $user, $branchId);
        })->count();

        return [
            'all' => $all,
            'incoming' => $incoming,
            'outgoing' => $outgoing,
        ];
    }

    /**
     * @param  Builder<Transfer>  $query
     */
    private function applyVisibility(Builder $query, User $user): void
    {
        $branchIds = $user->visibleBranchIds();

        if ($branchIds === null) {
            return;
        }

        $query->where(function (Builder $builder) use ($branchIds): void {
            $builder->whereIn('from_branch_id', $branchIds)
                ->orWhereIn('to_branch_id', $branchIds);
        });
    }

    /**
     * @param  Builder<Transfer>  $query
     */
    private function applyBoxFilter(Builder $query, User $user, mixed $box, ?int $branchId): void
    {
        $box = filled($box) ? (string) $box : null;

        if ($box === 'incoming') {
            $this->applyIncomingScope($query, $user, $branchId);

            return;
        }

        if ($box === 'outgoing') {
            $this->applyOutgoingScope($query, $user, $branchId);
        }
    }

    /**
     * @param  Builder<Transfer>  $query
     */
    private function applyIncomingScope(Builder $query, User $user, ?int $branchId): void
    {
        if ($branchId !== null) {
            $query->where('to_branch_id', $branchId);

            return;
        }

        $branchIds = $user->visibleBranchIds();

        if ($branchIds === null) {
            if ($user->workingBranchId() !== null) {
                $query->where('to_branch_id', (int) $user->workingBranchId());
            }

            return;
        }

        $query->whereIn('to_branch_id', $branchIds);
    }

    /**
     * @param  Builder<Transfer>  $query
     */
    private function applyOutgoingScope(Builder $query, User $user, ?int $branchId): void
    {
        if ($branchId !== null) {
            $query->where('from_branch_id', $branchId);

            return;
        }

        $branchIds = $user->visibleBranchIds();

        if ($branchIds === null) {
            if ($user->workingBranchId() !== null) {
                $query->where('from_branch_id', (int) $user->workingBranchId());
            }

            return;
        }

        $query->whereIn('from_branch_id', $branchIds);
    }

    /**
     * @param  Builder<Transfer>  $query
     * @param  array{status?: string|null, branch_id?: int|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (filled($filters['status'] ?? null)) {
            $query->where('status', (string) $filters['status']);
        }

        if (filled($filters['branch_id'] ?? null)) {
            $branchId = (int) $filters['branch_id'];
            $query->where(function (Builder $builder) use ($branchId): void {
                $builder->where('from_branch_id', $branchId)
                    ->orWhere('to_branch_id', $branchId);
            });
        }
    }

    private function assertCanSendFrom(User $user, int $fromBranchId): void
    {
        if (! $user->canSeeBranch($fromBranchId)) {
            throw ValidationException::withMessages([
                'from_branch_id' => ['You can only send transfers from your branch.'],
            ]);
        }
    }

    private function assertCanReceive(User $user, Transfer $transfer): void
    {
        if (! $user->canSeeBranch((int) $transfer->to_branch_id)) {
            throw ValidationException::withMessages([
                'transfer' => ['You can only receive transfers for your branch.'],
            ]);
        }
    }

    private function assertOwns(User $user, Transfer $transfer): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $transfer->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $user->canSeeBranch((int) $transfer->from_branch_id) && ! $user->canSeeBranch((int) $transfer->to_branch_id)) {
            abort(404);
        }
    }

    /**
     * Average cost of the product in the sending branch, which is what leaves its inventory.
     */
    private function branchUnitCost(Product $product, int $branchId): ?int
    {
        $avgCost = (int) Stock::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->value('avg_cost');

        return $avgCost > 0 ? $avgCost : $product->cost;
    }

    /**
     * The cost recorded when the goods left, so goods in transit always clear at the value they were sent with.
     */
    private function sentUnitCost(Transfer $transfer, Product $product): ?int
    {
        $unitCost = StockMovement::query()
            ->where('reference_type', 'transfer')
            ->where('reference_id', $transfer->id)
            ->where('product_id', $product->id)
            ->where('type', StockMovementType::TransferOut->value)
            ->value('unit_cost');

        return $unitCost !== null ? (int) $unitCost : $product->cost;
    }

    private function assertBranchUsable(Subscriber $subscriber, int $branchId, string $errorKey): void
    {
        $exists = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('is_active', true)
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                $errorKey => ['The selected branch is invalid.'],
            ]);
        }
    }

    private function productOrFail(Subscriber $subscriber, int $productId): Product
    {
        $product = Product::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($productId)
            ->whereNull('archived_at')
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => ['Product not found.'],
            ]);
        }

        return $product;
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
