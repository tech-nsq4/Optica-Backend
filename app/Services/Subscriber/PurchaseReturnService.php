<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\SupplierPaymentMethod;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\PurchaseLine;
use App\Models\Subscriber\PurchaseReturn;
use App\Models\Subscriber\PurchaseReturnLine;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends goods of a posted purchase invoice back to its supplier at the stock's average cost.
 */
class PurchaseReturnService
{
    private const TIMEZONE = 'Asia/Riyadh';

    private const RELATIONS = ['supplier', 'branch', 'creator', 'purchaseInvoice', 'lines.product'];

    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private JournalPostingService $journalPostingService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @param  array{supplier_id?: int|null, branch_id?: int|null, purchase_invoice_id?: int|null, from?: string|null, to?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, PurchaseReturn>
     */
    public function list(User $user, array $filters = []): LengthAwarePaginator
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);

        return PurchaseReturn::query()
            ->with(self::RELATIONS)
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when(filled($filters['supplier_id'] ?? null), fn ($query) => $query->where('supplier_id', (int) $filters['supplier_id']))
            ->when(filled($filters['purchase_invoice_id'] ?? null), fn ($query) => $query->where('purchase_invoice_id', (int) $filters['purchase_invoice_id']))
            ->when(filled($filters['from'] ?? null), fn ($query) => $query->whereDate('return_date', '>=', (string) $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($query) => $query->whereDate('return_date', '<=', (string) $filters['to']))
            ->orderByDesc('return_date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function find(User $user, PurchaseReturn $purchaseReturn): PurchaseReturn
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $purchaseReturn->subscriber_id !== (int) $subscriber->id || ! $user->canSeeBranch((int) $purchaseReturn->branch_id)) {
            abort(404);
        }

        return $purchaseReturn->loadMissing(self::RELATIONS);
    }

    /**
     * Quantities of each purchase line that can still go back to the supplier.
     *
     * @return array<int, array{returned_qty: int, returned_net: int, returned_vat: int}>
     */
    public function returnedByLine(PurchaseInvoice $purchase): array
    {
        return PurchaseReturnLine::query()
            ->join('purchase_returns as pr', 'pr.id', '=', 'purchase_return_lines.purchase_return_id')
            ->where('pr.purchase_invoice_id', $purchase->id)
            ->groupBy('purchase_return_lines.purchase_line_id')
            ->selectRaw('purchase_return_lines.purchase_line_id, SUM(purchase_return_lines.qty) as qty, SUM(purchase_return_lines.net) as net, SUM(purchase_return_lines.vat) as vat')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->purchase_line_id => [
                'returned_qty' => (int) $row->qty,
                'returned_net' => (int) $row->net,
                'returned_vat' => (int) $row->vat,
            ]])
            ->all();
    }

    /**
     * @param  array{
     *     return_date?: string|null,
     *     reason?: string|null,
     *     lines: list<array{purchase_line_id: int, qty: int}>,
     *     refund?: array{amount: int, method: string, reference?: string|null}|null
     * }  $data
     */
    public function create(User $user, PurchaseInvoice $purchase, array $data): PurchaseReturn
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $purchase->subscriber_id !== (int) $subscriber->id || ! $user->canSeeBranch((int) $purchase->branch_id)) {
            abort(404);
        }

        $returnDate = filled($data['return_date'] ?? null)
            ? Carbon::parse((string) $data['return_date'])->toDateString()
            : Carbon::now(self::TIMEZONE)->toDateString();

        $this->assertPostable($subscriber->id, $returnDate);

        $purchaseReturn = DB::transaction(function () use ($user, $subscriber, $purchase, $data, $returnDate): PurchaseReturn {
            /** @var PurchaseInvoice $locked */
            $locked = PurchaseInvoice::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PurchaseInvoiceStatus::Posted) {
                throw ValidationException::withMessages([
                    'purchase' => ['Only posted purchase invoices can be returned.'],
                ]);
            }

            if ($returnDate < (string) $locked->invoice_date?->toDateString()) {
                throw ValidationException::withMessages([
                    'return_date' => ['The return date cannot be before the purchase invoice date.'],
                ]);
            }

            $purchaseLines = $locked->lines()->with('product')->get()->keyBy('id');
            $returned = $this->returnedByLine($locked);
            $prepared = $this->prepareLines($locked, $purchaseLines->all(), $returned, $data['lines']);

            $subtotal = array_sum(array_column($prepared, 'net'));
            $vat = array_sum(array_column($prepared, 'vat'));

            if ($this->returnsEverything($purchaseLines->all(), $returned, $prepared)) {
                $previous = PurchaseReturn::query()
                    ->where('purchase_invoice_id', $locked->id)
                    ->selectRaw('COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(vat), 0) as vat')
                    ->first();
                $subtotal = (int) $locked->subtotal - (int) $locked->discount - (int) ($previous->subtotal ?? 0);
                $vat = (int) $locked->vat - (int) ($previous->vat ?? 0);
            }

            $total = $subtotal + $vat;
            $newReturned = (int) $locked->returned + $total;
            $refundAmount = (int) ($data['refund']['amount'] ?? 0);

            if ($refundAmount > 0) {
                $refundable = max(0, (int) $locked->paid - ((int) $locked->total - $newReturned));
                if ($refundAmount > $refundable) {
                    throw ValidationException::withMessages([
                        'refund.amount' => ['The supplier can refund at most '.$refundable.' halalas on this return.'],
                    ]);
                }
            }

            $purchaseReturn = PurchaseReturn::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $locked->branch_id,
                'purchase_invoice_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'number' => $this->sequenceService->nextSubscriberNumber($subscriber->id, SequenceType::PurchaseReturn, $this->sequenceService->formatPurchaseReturnNumber(...), PurchaseReturn::class),
                'return_date' => $returnDate,
                'subtotal' => $subtotal,
                'vat' => $vat,
                'total' => $total,
                'refund_amount' => $refundAmount,
                'refund_method' => $refundAmount > 0 ? SupplierPaymentMethod::from((string) $data['refund']['method']) : null,
                'refund_reference' => $refundAmount > 0 && filled($data['refund']['reference'] ?? null) ? trim((string) $data['refund']['reference']) : null,
                'pieces_count' => array_sum(array_column($prepared, 'qty')),
                'reason' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null,
                'created_by' => $user->id,
            ]);

            $stockCost = 0;
            foreach ($prepared as $row) {
                $avgCost = (int) Stock::query()
                    ->where('branch_id', $locked->branch_id)
                    ->where('product_id', $row['product']->id)
                    ->lockForUpdate()
                    ->value('avg_cost');

                $this->stockService->move(
                    product: $row['product'],
                    branchId: (int) $locked->branch_id,
                    qtyDelta: -$row['qty'],
                    type: StockMovementType::SupplierReturn,
                    userId: $user->id,
                    unitCost: $avgCost,
                    referenceType: 'purchase_return',
                    referenceId: $purchaseReturn->id,
                );

                PurchaseReturnLine::query()->create([
                    'purchase_return_id' => $purchaseReturn->id,
                    'purchase_line_id' => $row['line']->id,
                    'product_id' => $row['product']->id,
                    'qty' => $row['qty'],
                    'net' => $row['net'],
                    'vat' => $row['vat'],
                    'avg_cost' => $avgCost,
                ]);

                $stockCost += $avgCost * $row['qty'];
            }

            $purchaseReturn->forceFill(['stock_cost' => $stockCost])->save();

            $locked->forceFill([
                'returned' => $newReturned,
                'paid' => (int) $locked->paid - $refundAmount,
            ])->save();

            $this->journalPostingService->postPurchaseReturn($purchaseReturn, $locked, $user->id);

            return $purchaseReturn;
        });

        return $purchaseReturn->load(self::RELATIONS);
    }

    /**
     * @param  array<int, PurchaseLine>  $purchaseLines
     * @param  array<int, array{returned_qty: int, returned_net: int, returned_vat: int}>  $returned
     * @param  list<array{purchase_line_id: int, qty: int}>  $requested
     * @return list<array{line: PurchaseLine, product: Product, qty: int, net: int, vat: int}>
     */
    private function prepareLines(PurchaseInvoice $purchase, array $purchaseLines, array $returned, array $requested): array
    {
        $prepared = [];

        foreach (array_values($requested) as $index => $row) {
            $line = $purchaseLines[(int) $row['purchase_line_id']] ?? null;

            if ($line === null || $line->product === null) {
                throw ValidationException::withMessages([
                    "lines.{$index}.purchase_line_id" => ['This line is not on the purchase invoice.'],
                ]);
            }

            $already = $returned[$line->id] ?? ['returned_qty' => 0, 'returned_net' => 0, 'returned_vat' => 0];
            $remaining = (int) $line->qty - $already['returned_qty'];
            $qty = (int) $row['qty'];

            if ($remaining < 1) {
                throw ValidationException::withMessages([
                    "lines.{$index}.qty" => ['This line was already returned in full.'],
                ]);
            }

            if ($qty < 1 || $qty > $remaining) {
                throw ValidationException::withMessages([
                    "lines.{$index}.qty" => ["Return qty must be between 1 and {$remaining}."],
                ]);
            }

            $product = $line->product;
            $this->stockService->assertCostKnown($product, [(int) $purchase->branch_id], "lines.{$index}.purchase_line_id");

            $inStock = (int) Stock::query()
                ->where('branch_id', $purchase->branch_id)
                ->where('product_id', $product->id)
                ->value('qty');

            if ($qty > $inStock) {
                throw ValidationException::withMessages([
                    "lines.{$index}.qty" => ['Only '.$inStock.' pieces of '.$product->sku.' are in stock at this branch.'],
                ]);
            }

            $isLastOfLine = $qty === $remaining;

            $prepared[] = [
                'line' => $line,
                'product' => $product,
                'qty' => $qty,
                'net' => $isLastOfLine
                    ? (int) $line->line_total - $already['returned_net']
                    : (int) round((int) $line->line_total * $qty / (int) $line->qty),
                'vat' => $isLastOfLine
                    ? (int) $line->vat - $already['returned_vat']
                    : (int) round((int) $line->vat * $qty / (int) $line->qty),
            ];
        }

        return $prepared;
    }

    /**
     * Whether this return takes the invoice to fully returned, so its totals close the invoice exactly.
     *
     * @param  array<int, PurchaseLine>  $purchaseLines
     * @param  array<int, array{returned_qty: int, returned_net: int, returned_vat: int}>  $returned
     * @param  list<array{line: PurchaseLine, qty: int}>  $prepared
     */
    private function returnsEverything(array $purchaseLines, array $returned, array $prepared): bool
    {
        $returningNow = [];
        foreach ($prepared as $row) {
            $returningNow[$row['line']->id] = ($returningNow[$row['line']->id] ?? 0) + $row['qty'];
        }

        foreach ($purchaseLines as $lineId => $line) {
            $totalReturned = ($returned[$lineId]['returned_qty'] ?? 0) + ($returningNow[$lineId] ?? 0);
            if ($totalReturned < (int) $line->qty) {
                return false;
            }
        }

        return true;
    }

    private function assertPostable(int $subscriberId, string $date): void
    {
        $lockedUntil = AccountingPeriodLock::query()->where('subscriber_id', $subscriberId)->value('locked_until');
        if ($lockedUntil !== null && $date <= Carbon::parse($lockedUntil)->toDateString()) {
            throw ValidationException::withMessages([
                'return_date' => ['Accounting period is locked until '.Carbon::parse($lockedUntil)->toDateString().'.'],
            ]);
        }

        $this->fiscalYearGuard->assertOpen($subscriberId, $date, 'return_date');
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
