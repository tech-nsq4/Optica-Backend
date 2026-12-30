<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\StockReceipt;
use App\Models\Subscriber\StockReceiptItem;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockReceiptService
{
    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @return Collection<int, Supplier>
     */
    public function listSuppliers(User $user, bool $activeOnly = true): Collection
    {
        $subscriber = $this->subscriberOrFail($user);

        return Supplier::query()
            ->where('subscriber_id', $subscriber->id)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{
     *     name: string,
     *     phone?: string|null,
     *     email?: string|null,
     *     vat_number?: string|null,
     *     payment_terms_days?: int|null,
     *     notes?: string|null,
     *     is_active?: bool
     * }  $data
     */
    public function createSupplier(User $user, array $data): Supplier
    {
        $subscriber = $this->subscriberOrFail($user);

        return Supplier::query()->create([
            'subscriber_id' => $subscriber->id,
            'name' => trim((string) $data['name']),
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'vat_number' => filled($data['vat_number'] ?? null) ? trim((string) $data['vat_number']) : null,
            'payment_terms_days' => (int) ($data['payment_terms_days'] ?? 30),
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function findReceipt(User $user, StockReceipt $receipt): StockReceipt
    {
        $this->assertOwnsReceipt($user, $receipt);

        return $receipt->loadMissing(['supplier', 'branch', 'receiver', 'items.product']);
    }

    /**
     * @param  array{
     *     supplier_id: int,
     *     branch_id: int,
     *     supplier_invoice_no?: string|null,
     *     note?: string|null,
     *     items: list<array{product_id: int, qty: int, unit_cost: int}>
     * }  $data
     */
    public function receive(User $user, array $data): StockReceipt
    {
        $subscriber = $this->subscriberOrFail($user);
        $supplierId = (int) $data['supplier_id'];
        $branchId = (int) $data['branch_id'];
        $items = array_values($data['items']);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => ['Add at least one product.'],
            ]);
        }

        $supplier = Supplier::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($supplierId)
            ->where('is_active', true)
            ->first();

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => ['The selected supplier is invalid.'],
            ]);
        }

        $this->assertBranchOwned($subscriber, $branchId);
        $this->accountingPeriodGuard->assertTodayOpen($subscriber->id);

        return DB::transaction(function () use ($user, $subscriber, $supplier, $branchId, $items, $data): StockReceipt {
            $number = $this->sequenceService->nextSubscriberNumber($subscriber->id, SequenceType::StockReceipt, $this->sequenceService->formatStockReceiptNumber(...), StockReceipt::class);

            $receipt = StockReceipt::query()->create([
                'subscriber_id' => $subscriber->id,
                'number' => $number,
                'supplier_id' => $supplier->id,
                'branch_id' => $branchId,
                'supplier_invoice_no' => $data['supplier_invoice_no'] ?? null,
                'received_by' => $user->id,
                'received_at' => now(),
                'note' => $data['note'] ?? null,
                'items_count' => 0,
                'pieces_count' => 0,
                'total_cost' => 0,
            ]);

            $pieces = 0;
            $totalCost = 0;
            $sort = 1;

            foreach ($items as $row) {
                $product = Product::query()
                    ->where('subscriber_id', $subscriber->id)
                    ->whereKey((int) $row['product_id'])
                    ->first();

                if ($product === null) {
                    throw ValidationException::withMessages([
                        'items' => ['One or more products are invalid.'],
                    ]);
                }

                if (! $product->track_stock) {
                    throw ValidationException::withMessages([
                        'items' => ["Product {$product->name} does not track stock."],
                    ]);
                }

                $qty = (int) $row['qty'];
                $unitCost = (int) $row['unit_cost'];

                if ($qty < 1) {
                    throw ValidationException::withMessages([
                        'items' => ['Quantity must be at least 1.'],
                    ]);
                }

                if ($unitCost < 0) {
                    throw ValidationException::withMessages([
                        'items' => ['Unit cost cannot be negative.'],
                    ]);
                }

                $this->stockService->assertCostKnown($product, [$branchId], 'items');

                $lineTotal = $qty * $unitCost;

                StockReceiptItem::query()->create([
                    'stock_receipt_id' => $receipt->id,
                    'product_id' => $product->id,
                    'qty' => $qty,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                    'sort' => $sort,
                ]);

                $this->stockService->move(
                    product: $product,
                    branchId: $branchId,
                    qtyDelta: $qty,
                    type: StockMovementType::Receipt,
                    userId: $user->id,
                    unitCost: $unitCost,
                    referenceType: 'stock_receipt',
                    referenceId: $receipt->id,
                );

                if ($product->cost === null || $product->cost === 0) {
                    $product->forceFill(['cost' => $unitCost])->save();
                }

                $pieces += $qty;
                $totalCost += $lineTotal;
                $sort++;
            }

            $receipt->forceFill([
                'items_count' => count($items),
                'pieces_count' => $pieces,
                'total_cost' => $totalCost,
            ])->save();

            $this->journalPostingService->postStockReceipt($receipt, $user->id);

            return $receipt->fresh(['supplier', 'branch', 'receiver', 'items.product']) ?? $receipt;
        });
    }

    private function assertOwnsReceipt(User $user, StockReceipt $receipt): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $receipt->subscriber_id !== (int) $subscriber->id) {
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
                'branch_id' => ['The selected branch is invalid.'],
            ]);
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
