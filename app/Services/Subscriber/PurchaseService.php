<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\PurchasePriceMode;
use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\SupplierPaymentMethod;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\PurchaseLine;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Supplier;
use App\Models\Subscriber\SupplierPayment;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     status?: string|null,
     *     branch_id?: int|null,
     *     q?: string|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, PurchaseInvoice>,
     *     kpis: array{
     *         month_subtotal: int,
     *         month_vat: int,
     *         due_to_suppliers: int,
     *         unpaid_count: int,
     *         nearest_due: array{due_date: string, supplier_name: string, remaining: int}|null
     *     }
     * }
     */
    public function list(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = PurchaseInvoice::query()
            ->with(['supplier', 'branch'])
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('invoice_date')
            ->orderByDesc('id');

        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function ($builder) use ($q): void {
                $builder->where('number', 'like', "%{$q}%")
                    ->orWhere('supplier_invoice_no', 'like', "%{$q}%")
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$q}%"));
            });
        }

        $status = $filters['status'] ?? null;
        if (filled($status)) {
            $this->applyPaymentStatusFilter($query, (string) $status);
        }

        /** @var LengthAwarePaginator<int, PurchaseInvoice> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25));

        return [
            'paginator' => $paginator,
            'kpis' => $this->kpis($subscriber, $branchIds),
        ];
    }

    public function find(User $user, PurchaseInvoice $purchase): PurchaseInvoice
    {
        $this->assertOwns($user, $purchase);

        return $purchase->loadMissing([
            'supplier',
            'branch',
            'creator',
            'poster',
            'lines' => fn ($query) => $query->with('product')->withSum('returnLines as returned_qty', 'qty'),
            'payments',
            'returns',
        ]);
    }

    /**
     * @param  array{
     *     status?: string,
     *     supplier_id: int,
     *     branch_id: int,
     *     supplier_invoice_no?: string|null,
     *     invoice_date: string,
     *     due_date?: string|null,
     *     tax_rate?: float|int|string|null,
     *     price_mode?: string|null,
     *     discount?: int|null,
     *     note?: string|null,
     *     lines: list<array{product_id: int, qty: int, unit_cost: int}>,
     *     payment?: array{amount: int, method: string, reference?: string|null}|null
     * }  $data
     */
    public function create(User $user, array $data): PurchaseInvoice
    {
        $subscriber = $this->subscriberOrFail($user);
        $status = PurchaseInvoiceStatus::from((string) ($data['status'] ?? PurchaseInvoiceStatus::Draft->value));
        $supplier = $this->supplierOrFail($subscriber, (int) $data['supplier_id']);
        $branchId = (int) $data['branch_id'];
        $this->assertBranchOwned($subscriber, $branchId);

        $supplierInvoiceNo = filled($data['supplier_invoice_no'] ?? null)
            ? trim((string) $data['supplier_invoice_no'])
            : null;

        if ($supplierInvoiceNo !== null) {
            $this->assertUniqueSupplierInvoice($subscriber->id, $supplier->id, $supplierInvoiceNo);
        }

        $lines = array_values($data['lines']);
        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => ['Add at least one product line.'],
            ]);
        }

        $priceMode = PurchasePriceMode::from((string) ($data['price_mode'] ?? PurchasePriceMode::Exclusive->value));
        $taxRate = round((float) ($data['tax_rate'] ?? 15), 2);
        $discount = max(0, (int) ($data['discount'] ?? 0));

        return DB::transaction(function () use ($user, $subscriber, $supplier, $branchId, $status, $supplierInvoiceNo, $lines, $priceMode, $taxRate, $discount, $data): PurchaseInvoice {
            $number = $this->sequenceService->nextSubscriberNumber($subscriber->id, SequenceType::Purchase, $this->sequenceService->formatPurchaseNumber(...), PurchaseInvoice::class);

            $purchase = PurchaseInvoice::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'number' => $number,
                'supplier_id' => $supplier->id,
                'supplier_invoice_no' => $supplierInvoiceNo,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'status' => PurchaseInvoiceStatus::Draft,
                'price_mode' => $priceMode,
                'tax_rate' => $taxRate,
                'discount' => $discount,
                'note' => $data['note'] ?? null,
                'created_by' => $user->id,
            ]);

            $this->syncLines($purchase, $subscriber, $lines, $priceMode, $taxRate, $discount);

            if ($status === PurchaseInvoiceStatus::Posted) {
                $purchase = $this->postDraft($user, $purchase->fresh() ?? $purchase);
            }

            if (isset($data['payment']) && is_array($data['payment']) && (int) ($data['payment']['amount'] ?? 0) > 0) {
                $fresh = $purchase->fresh() ?? $purchase;
                if ($fresh->status !== PurchaseInvoiceStatus::Posted) {
                    throw ValidationException::withMessages([
                        'payment' => ['Payment is only allowed on posted purchase invoices.'],
                    ]);
                }

                $purchase = $this->pay($user, $fresh, $data['payment']);
            }

            return $this->find($user, $purchase->fresh() ?? $purchase);
        });
    }

    /**
     * Replaces the data and lines of a draft. Totals are recalculated; stock and accounts are untouched until posting.
     *
     * @param  array{
     *     supplier_id: int,
     *     branch_id: int,
     *     supplier_invoice_no?: string|null,
     *     invoice_date: string,
     *     due_date?: string|null,
     *     tax_rate?: float|int|string|null,
     *     price_mode?: string|null,
     *     discount?: int|null,
     *     note?: string|null,
     *     lines: list<array{product_id: int, qty: int, unit_cost: int}>
     * }  $data
     */
    public function update(User $user, PurchaseInvoice $purchase, array $data): PurchaseInvoice
    {
        $this->assertOwns($user, $purchase);
        $subscriber = $this->subscriberOrFail($user);

        return DB::transaction(function () use ($user, $subscriber, $purchase, $data): PurchaseInvoice {
            $draft = $this->lockDraft($purchase, 'edited');
            $supplier = $this->supplierOrFail($subscriber, (int) $data['supplier_id']);
            $branchId = (int) $data['branch_id'];
            $this->assertBranchOwned($subscriber, $branchId);

            $supplierInvoiceNo = filled($data['supplier_invoice_no'] ?? null)
                ? trim((string) $data['supplier_invoice_no'])
                : null;

            if ($supplierInvoiceNo !== null) {
                $this->assertUniqueSupplierInvoice($subscriber->id, $supplier->id, $supplierInvoiceNo, (int) $draft->id);
            }

            $priceMode = isset($data['price_mode'])
                ? PurchasePriceMode::from((string) $data['price_mode'])
                : $draft->price_mode;
            $taxRate = round((float) ($data['tax_rate'] ?? $draft->tax_rate), 2);

            $draft->forceFill([
                'supplier_id' => $supplier->id,
                'branch_id' => $branchId,
                'supplier_invoice_no' => $supplierInvoiceNo,
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'price_mode' => $priceMode,
                'tax_rate' => $taxRate,
                'note' => $data['note'] ?? null,
            ])->save();

            $draft->lines()->delete();
            $this->syncLines($draft, $subscriber, array_values($data['lines']), $priceMode, $taxRate, max(0, (int) ($data['discount'] ?? 0)));

            return $this->find($user, $draft->fresh() ?? $draft);
        });
    }

    public function delete(User $user, PurchaseInvoice $purchase): void
    {
        $this->assertOwns($user, $purchase);

        DB::transaction(function () use ($user, $purchase): void {
            $draft = $this->lockDraft($purchase, 'deleted');

            $this->auditLogger->record($user, 'purchase.draft_deleted', $draft, [
                'number' => $draft->number,
                'supplier_id' => (int) $draft->supplier_id,
                'supplier_invoice_no' => $draft->supplier_invoice_no,
                'total' => (int) $draft->total,
            ]);

            $draft->delete();
        });
    }

    public function post(User $user, PurchaseInvoice $purchase): PurchaseInvoice
    {
        $this->assertOwns($user, $purchase);

        return DB::transaction(function () use ($user, $purchase): PurchaseInvoice {
            $locked = PurchaseInvoice::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            return $this->find($user, $this->postDraft($user, $locked));
        });
    }

    /**
     * @param  array{amount: int, method: string, reference?: string|null}  $data
     */
    public function pay(User $user, PurchaseInvoice $purchase, array $data): PurchaseInvoice
    {
        $this->assertOwns($user, $purchase);

        return DB::transaction(function () use ($user, $purchase, $data): PurchaseInvoice {
            $locked = PurchaseInvoice::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseInvoiceStatus::Posted) {
                throw ValidationException::withMessages([
                    'purchase' => ['Only posted purchase invoices can be paid.'],
                ]);
            }

            $amount = (int) $data['amount'];
            if ($amount < 1) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment amount must be at least 1 halala.'],
                ]);
            }

            $remaining = $locked->remaining();
            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => ['Payment exceeds remaining balance.'],
                ]);
            }

            $this->accountingPeriodGuard->assertTodayOpen((int) $locked->subscriber_id);

            $payment = SupplierPayment::query()->create([
                'subscriber_id' => $locked->subscriber_id,
                'purchase_invoice_id' => $locked->id,
                'amount' => $amount,
                'method' => SupplierPaymentMethod::from((string) $data['method']),
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'paid_at' => now(),
                'created_by' => $user->id,
            ]);

            $locked->forceFill([
                'paid' => (int) $locked->paid + $amount,
            ])->save();

            $this->journalPostingService->postSupplierPayment($payment, $locked, $user->id);

            return $this->find($user, $locked->fresh() ?? $locked);
        });
    }

    private function lockDraft(PurchaseInvoice $purchase, string $action): PurchaseInvoice
    {
        $locked = PurchaseInvoice::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

        if (! $locked->status->isEditable()) {
            throw ValidationException::withMessages([
                'purchase' => ["Only draft purchase invoices can be {$action}."],
            ]);
        }

        return $locked;
    }

    private function postDraft(User $user, PurchaseInvoice $purchase): PurchaseInvoice
    {
        if ($purchase->status !== PurchaseInvoiceStatus::Draft) {
            throw ValidationException::withMessages([
                'purchase' => ['Only draft purchase invoices can be posted.'],
            ]);
        }

        $this->accountingPeriodGuard->assertOpen((int) $purchase->subscriber_id, $purchase->invoice_date->toDateString(), 'invoice_date');

        $purchase->loadMissing('lines.product');

        if ($purchase->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => ['Add at least one product line before posting.'],
            ]);
        }

        foreach ($purchase->lines as $line) {
            $product = $line->product;
            if ($product === null || (int) $product->subscriber_id !== (int) $purchase->subscriber_id) {
                throw ValidationException::withMessages([
                    'lines' => ['One or more products are invalid.'],
                ]);
            }

            if (! $product->track_stock) {
                throw ValidationException::withMessages([
                    'lines' => ["Product {$product->name} does not track stock."],
                ]);
            }

            $this->stockService->assertCostKnown($product, [(int) $purchase->branch_id], 'lines');

            $netUnitCost = (int) $line->qty > 0
                ? (int) round(((int) $line->line_total) / (int) $line->qty)
                : (int) $line->unit_cost;

            $this->stockService->move(
                product: $product,
                branchId: (int) $purchase->branch_id,
                qtyDelta: (int) $line->qty,
                type: StockMovementType::Receipt,
                userId: $user->id,
                unitCost: $netUnitCost,
                referenceType: 'purchase_invoice',
                referenceId: $purchase->id,
            );

            if ($product->cost === null || $product->cost === 0) {
                $product->forceFill(['cost' => $netUnitCost])->save();
            }
        }

        $purchase->forceFill([
            'status' => PurchaseInvoiceStatus::Posted,
            'posted_by' => $user->id,
            'posted_at' => now(),
        ])->save();

        $this->journalPostingService->postPurchase($purchase, $user->id);

        return $purchase;
    }

    /**
     * @param  list<array{product_id: int, qty: int, unit_cost: int}>  $lines
     */
    private function syncLines(
        PurchaseInvoice $purchase,
        Subscriber $subscriber,
        array $lines,
        PurchasePriceMode $priceMode,
        float $taxRate,
        int $discount,
    ): void {
        $prepared = [];
        $gross = 0;
        $sort = 1;

        foreach ($lines as $row) {
            $product = Product::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereKey((int) $row['product_id'])
                ->first();

            if ($product === null) {
                throw ValidationException::withMessages([
                    'lines' => ['One or more products are invalid.'],
                ]);
            }

            if (! $product->track_stock) {
                throw ValidationException::withMessages([
                    'lines' => ["Product {$product->name} does not track stock."],
                ]);
            }

            $qty = (int) $row['qty'];
            $inputUnitCost = (int) $row['unit_cost'];

            if ($qty < 1) {
                throw ValidationException::withMessages([
                    'lines' => ['Quantity must be at least 1.'],
                ]);
            }

            if ($inputUnitCost < 0) {
                throw ValidationException::withMessages([
                    'lines' => ['Unit cost cannot be negative.'],
                ]);
            }

            $unitCostExVat = $this->unitCostExVat($inputUnitCost, $priceMode, $taxRate);
            $lineGross = $qty * $unitCostExVat;
            $gross += $lineGross;

            $prepared[] = [
                'product_id' => $product->id,
                'qty' => $qty,
                'unit_cost' => $unitCostExVat,
                'line_gross' => $lineGross,
                'sort' => $sort,
            ];
            $sort++;
        }

        if ($discount > $gross) {
            throw ValidationException::withMessages([
                'discount' => ['Discount cannot exceed the invoice subtotal.'],
            ]);
        }

        $allocatedDiscount = 0;
        $net = $gross - $discount;
        $vat = (int) round($net * ($taxRate / 100));
        $total = $net + $vat;

        foreach ($prepared as $index => $row) {
            $lineDiscount = 0;
            if ($discount > 0 && $gross > 0) {
                if ($index === count($prepared) - 1) {
                    $lineDiscount = $discount - $allocatedDiscount;
                } else {
                    $lineDiscount = (int) round($discount * ($row['line_gross'] / $gross));
                    $allocatedDiscount += $lineDiscount;
                }
            }

            $lineNet = $row['line_gross'] - $lineDiscount;
            $lineVat = (int) round($lineNet * ($taxRate / 100));

            PurchaseLine::query()->create([
                'purchase_invoice_id' => $purchase->id,
                'product_id' => $row['product_id'],
                'qty' => $row['qty'],
                'unit_cost' => $row['unit_cost'],
                'discount' => $lineDiscount,
                'vat' => $lineVat,
                'line_total' => $lineNet,
                'sort' => $row['sort'],
            ]);
        }

        $purchase->forceFill([
            'subtotal' => $gross,
            'discount' => $discount,
            'vat' => $vat,
            'total' => $total,
            'items_count' => count($prepared),
            'pieces_count' => array_sum(array_column($prepared, 'qty')),
        ])->save();
    }

    private function unitCostExVat(int $inputUnitCost, PurchasePriceMode $priceMode, float $taxRate): int
    {
        if ($priceMode === PurchasePriceMode::Exclusive || $taxRate <= 0) {
            return $inputUnitCost;
        }

        return (int) round($inputUnitCost / (1 + ($taxRate / 100)));
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{
     *     month_subtotal: int,
     *     month_vat: int,
     *     due_to_suppliers: int,
     *     unpaid_count: int,
     *     nearest_due: array{due_date: string, supplier_name: string, remaining: int}|null
     * }
     */
    private function kpis(Subscriber $subscriber, ?array $branchIds): array
    {
        $monthStart = now(BusinessTime::TIMEZONE)->startOfMonth()->toDateString();
        $monthEnd = now(BusinessTime::TIMEZONE)->endOfMonth()->toDateString();

        $posted = PurchaseInvoice::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('status', PurchaseInvoiceStatus::Posted)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds));

        $monthSubtotal = (int) (clone $posted)
            ->whereBetween('invoice_date', [$monthStart, $monthEnd])
            ->sum('subtotal');

        $monthVat = (int) (clone $posted)
            ->whereBetween('invoice_date', [$monthStart, $monthEnd])
            ->sum(DB::raw('vat'));

        $dueRows = (clone $posted)
            ->with('supplier:id,name')
            ->whereRaw('(total - returned - paid) > 0')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get(['id', 'supplier_id', 'due_date', 'total', 'returned', 'paid']);

        $dueToSuppliers = (int) $dueRows->sum(fn (PurchaseInvoice $p): int => $p->remaining());
        $nearest = $dueRows->first(fn (PurchaseInvoice $purchase): bool => $purchase->due_date !== null);

        return [
            'month_subtotal' => $monthSubtotal,
            'month_vat' => $monthVat,
            'due_to_suppliers' => $dueToSuppliers,
            'unpaid_count' => $dueRows->count(),
            'nearest_due' => $nearest === null ? null : [
                'due_date' => $nearest->due_date?->toDateString() ?? '',
                'supplier_name' => $nearest->supplier?->name ?? '',
                'remaining' => $nearest->remaining(),
            ],
        ];
    }

    private function applyPaymentStatusFilter($query, string $status): void
    {
        match ($status) {
            'draft' => $query->where('status', PurchaseInvoiceStatus::Draft),
            'unpaid' => $query->where('status', PurchaseInvoiceStatus::Posted)
                ->where('paid', 0)
                ->whereRaw('(total - returned) > 0'),
            'partial' => $query->where('status', PurchaseInvoiceStatus::Posted)
                ->where('paid', '>', 0)
                ->whereRaw('(total - returned - paid) > 0'),
            'paid' => $query->where('status', PurchaseInvoiceStatus::Posted)
                ->whereRaw('(total - returned - paid) <= 0'),
            default => $query->where('status', $status),
        };
    }

    private function assertUniqueSupplierInvoice(int $subscriberId, int $supplierId, string $supplierInvoiceNo, ?int $exceptId = null): void
    {
        $exists = PurchaseInvoice::query()
            ->where('subscriber_id', $subscriberId)
            ->where('supplier_id', $supplierId)
            ->where('supplier_invoice_no', $supplierInvoiceNo)
            ->where('status', '!=', PurchaseInvoiceStatus::Void)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'supplier_invoice_no' => ['This supplier invoice number is already registered.'],
            ]);
        }
    }

    private function supplierOrFail(Subscriber $subscriber, int $supplierId): Supplier
    {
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

        return $supplier;
    }

    private function assertOwns(User $user, PurchaseInvoice $purchase): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $purchase->subscriber_id !== (int) $subscriber->id || ! $user->canSeeBranch((int) $purchase->branch_id)) {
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
