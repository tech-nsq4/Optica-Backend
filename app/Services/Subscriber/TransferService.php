<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\TransferStatus;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Transfer;
use App\Models\Subscriber\TransferItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferService
{
    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private JournalPostingService $journalPostingService,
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
        $this->applyBoxFilter($query, $user, $filters['box'] ?? null);
        $this->applyFilters($query, $filters);

        /** @var LengthAwarePaginator<int, Transfer> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25));

        return [
            'paginator' => $paginator,
            'counts' => $this->boxCounts($subscriber, $user),
        ];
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

        $this->assertBranchOwned($subscriber, $fromBranchId);
        $this->assertBranchOwned($subscriber, $toBranchId);
        $this->assertCanSendFrom($user, $fromBranchId);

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
                    unitCost: $product->cost,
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
                    $unitCost = (int) (Stock::query()
                        ->where('branch_id', $locked->from_branch_id)
                        ->where('product_id', $product->id)
                        ->value('avg_cost') ?? $product->cost);

                    $this->stockService->move(
                        product: $product,
                        branchId: (int) $locked->to_branch_id,
                        qtyDelta: $receivedQty,
                        type: StockMovementType::TransferIn,
                        userId: $user->id,
                        unitCost: $unitCost,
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
                    unitCost: $product->cost,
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
    private function boxCounts(Subscriber $subscriber, User $user): array
    {
        $base = Transfer::query()->where('subscriber_id', $subscriber->id);
        $this->applyVisibility($base, $user);

        $all = (clone $base)->count();

        $incoming = (clone $base)->where(function (Builder $query) use ($user): void {
            $this->applyIncomingScope($query, $user);
        })->where('status', TransferStatus::InTransit->value)->count();

        $outgoing = (clone $base)->where(function (Builder $query) use ($user): void {
            $this->applyOutgoingScope($query, $user);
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
    private function applyBoxFilter(Builder $query, User $user, mixed $box): void
    {
        $box = filled($box) ? (string) $box : null;

        if ($box === 'incoming') {
            $this->applyIncomingScope($query, $user);

            return;
        }

        if ($box === 'outgoing') {
            $this->applyOutgoingScope($query, $user);
        }
    }

    /**
     * @param  Builder<Transfer>  $query
     */
    private function applyIncomingScope(Builder $query, User $user): void
    {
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
    private function applyOutgoingScope(Builder $query, User $user): void
    {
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

    private function assertBranchOwned(Subscriber $subscriber, int $branchId): void
    {
        $exists = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'branch_id' => ['Branch not found.'],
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
