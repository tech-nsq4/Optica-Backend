<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportService
{
    private const TIMEZONE = 'Asia/Riyadh';

    /**
     * @param  array{preset?: string|null, from?: string|null, to?: string|null, branch_id?: int|null, branch?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function show(User $user, string $tab, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertTabPermission($user, $tab);
        $period = $this->resolvePeriod($filters);
        $branchIds = $this->allowedBranchIds(
            $user,
            $subscriber,
            isset($filters['branch_id']) ? (int) $filters['branch_id'] : (isset($filters['branch']) ? (int) $filters['branch'] : null),
        );

        $payload = match ($tab) {
            'sales' => $this->salesReport($subscriber, $branchIds, $period),
            'branches' => $this->branchesReport($subscriber, $branchIds, $period),
            'payments' => $this->paymentsReport($subscriber, $branchIds, $period),
            'staff' => $this->staffReport($subscriber, $branchIds, $period),
            'commissions' => $this->commissionsReport($subscriber, $branchIds, $period),
            'products' => ['products' => $this->productsReport($subscriber->id, $branchIds, $period['from'], $period['to'])],
            'categories' => ['categories' => $this->salesByCategory($subscriber->id, $branchIds, $period['from'], $period['to'])],
            'vat' => $this->vatReport($subscriber, $branchIds, $period),
            'insurance' => $this->insuranceReport($subscriber, $branchIds, $period),
            'stock' => $this->stockReport($subscriber, $branchIds, $period),
            'movements' => $this->movementsReport($subscriber, $branchIds, $period),
            'as_of', 'as-of' => $this->asOfReport($subscriber, $branchIds, $period),
            'orders' => $this->ordersReport($subscriber, $branchIds, $period),
            'costs', 'profit', 'profits' => $this->costsReport($subscriber, $branchIds, $period),
            default => throw ValidationException::withMessages([
                'tab' => ['Unknown report tab.'],
            ]),
        };

        return array_merge([
            'tab' => match ($tab) {
                'as-of' => 'as_of',
                'profit', 'profits', 'costs' => 'profits',
                default => $tab,
            },
            'period' => [
                'preset' => $period['preset'],
                'from' => $period['from']->toDateString(),
                'to' => $period['to']->toDateString(),
                'label' => $period['label'],
                'previous_from' => $period['previous_from']->toDateString(),
                'previous_to' => $period['previous_to']->toDateString(),
            ],
            'branch_ids' => $branchIds,
            'currency' => 'SAR',
            'amounts_unit' => 'halalas',
            'can_costs' => $user->role_id === null || $user->hasPermission('reports.profit'),
            'can_insurance' => $user->role_id === null || $user->hasPermission('insurance.view'),
        ], $payload);
    }

    /**
     * @param  array{type?: string, preset?: string|null, from?: string|null, to?: string|null, branch_id?: int|null, branch?: int|null}  $filters
     */
    public function export(User $user, array $filters): StreamedResponse
    {
        $type = (string) ($filters['type'] ?? 'accountant');
        if (! in_array($type, ['accountant', 'profits', 'costs'], true)) {
            throw ValidationException::withMessages([
                'type' => ['Supported export types: accountant, profits.'],
            ]);
        }

        $subscriber = $this->subscriberOrFail($user);

        if (in_array($type, ['profits', 'costs'], true)) {
            $this->assertTabPermission($user, 'profits');
        }

        $period = $this->resolvePeriod($filters);
        $branchIds = $this->allowedBranchIds(
            $user,
            $subscriber,
            isset($filters['branch_id']) ? (int) $filters['branch_id'] : (isset($filters['branch']) ? (int) $filters['branch'] : null),
        );

        if (in_array($type, ['profits', 'costs'], true)) {
            return $this->exportProfitsCsv($subscriber, $branchIds, $period);
        }

        $filename = sprintf(
            'opticflow-accountant-%s-%s.csv',
            $period['from']->toDateString(),
            $period['to']->toDateString(),
        );

        return response()->streamDownload(function () use ($subscriber, $branchIds, $period): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'invoice_number',
                'invoice_type',
                'issued_at',
                'branch_code',
                'branch_name',
                'customer_name',
                'sku',
                'line_name',
                'qty',
                'unit_price',
                'discount',
                'taxable',
                'vat_category',
                'vat_rate',
                'vat',
                'line_total',
                'invoice_total',
            ]);

            $query = DB::table('invoice_lines as il')
                ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
                ->leftJoin('branches as b', 'b.id', '=', 'i.branch_id')
                ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
                ->where('i.subscriber_id', $subscriber->id)
                ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value, InvoiceType::Debit->value])
                ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
                ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
                ->orderBy('i.issued_at')
                ->orderBy('i.id')
                ->orderBy('il.sort')
                ->orderBy('il.id')
                ->select([
                    'i.number',
                    'i.type',
                    'i.issued_at',
                    'i.total as invoice_total',
                    'b.code as branch_code',
                    'b.name as branch_name',
                    'c.name as customer_name',
                    'il.sku',
                    'il.name as line_name',
                    'il.qty',
                    'il.unit_price',
                    'il.discount',
                    'il.taxable',
                    'il.vat_category',
                    'il.vat_rate',
                    'il.vat',
                    'il.total as line_total',
                ]);

            foreach ($query->cursor() as $row) {
                $sign = $row->type === InvoiceType::Credit->value ? -1 : 1;
                fputcsv($out, [
                    $row->number,
                    $row->type,
                    Carbon::parse($row->issued_at)->timezone(self::TIMEZONE)->toIso8601String(),
                    $row->branch_code,
                    $row->branch_name,
                    $row->customer_name,
                    $row->sku,
                    $row->line_name,
                    (int) $row->qty * $sign,
                    (int) $row->unit_price,
                    (int) $row->discount * $sign,
                    (int) $row->taxable * $sign,
                    $row->vat_category,
                    (int) $row->vat_rate,
                    (int) $row->vat * $sign,
                    (int) $row->line_total * $sign,
                    (int) $row->invoice_total * $sign,
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{preset: string, from: Carbon, to: Carbon, previous_from: Carbon, previous_to: Carbon, label: string}  $period
     * @return array<string, mixed>
     */
    private function salesReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $netSales = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'total');
        $previousNet = $this->invoiceSum($subscriber->id, $branchIds, $period['previous_from'], $period['previous_to'], 'total');
        $salesCount = $this->invoiceCount($subscriber->id, $branchIds, $period['from'], $period['to'], InvoiceType::Sale->value);
        $creditCount = $this->invoiceCount($subscriber->id, $branchIds, $period['from'], $period['to'], InvoiceType::Credit->value);
        $avgInvoice = $salesCount > 0 ? (int) round($netSales / $salesCount) : 0;

        $delivered = $this->deliveredOrdersStats($subscriber->id, $branchIds, $period['from'], $period['to']);

        $changePct = null;
        if ($previousNet > 0) {
            $changePct = round((($netSales - $previousNet) / $previousNet) * 100, 1);
        }

        $gross = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'gross');
        $discount = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'discount');
        $vat = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'vat');
        $taxable = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'taxable');
        $insurance = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'insurance_share');
        $returns = $this->invoiceSumForType($subscriber->id, $branchIds, $period['from'], $period['to'], InvoiceType::Credit->value, 'total');
        $customerPaid = $this->customerPaidSum($subscriber->id, $branchIds, $period['from'], $period['to']);

        return [
            'kpis' => [
                'net_sales' => $netSales,
                'net_sales_change_pct' => $changePct,
                'invoice_count' => $salesCount,
                'credit_note_count' => $creditCount,
                'avg_invoice' => $avgInvoice,
                'glasses_delivered' => $delivered['count'],
                'avg_fulfillment_days' => $delivered['avg_days'],
            ],
            'summary' => [
                'invoices' => $salesCount,
                'credit_notes' => $creditCount,
                'gross' => $gross,
                'discount' => $discount,
                'returns' => $returns,
                'vat' => $vat,
                'net' => $netSales,
                'net_ex_vat' => $taxable,
                'insurance' => $insurance,
                'customer_paid' => $customerPaid,
                'average' => $avgInvoice,
            ],
            'daily' => $this->dailySales($subscriber->id, $branchIds, $period['from'], $period['to']),
            'by_category' => $this->salesByCategory($subscriber->id, $branchIds, $period['from'], $period['to']),
            'top_products' => $this->topProducts($subscriber->id, $branchIds, $period['from'], $period['to']),
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon, label: string}  $period
     * @return array<string, mixed>
     */
    private function vatReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $rows = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('il.vat_category')
            ->selectRaw('il.vat_category')
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.taxable ELSE 0 END) as sales_taxable")
            ->selectRaw("SUM(CASE WHEN i.type = 'credit' THEN il.taxable ELSE 0 END) as credit_taxable")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.vat ELSE 0 END) as sales_vat")
            ->selectRaw("SUM(CASE WHEN i.type = 'credit' THEN il.vat ELSE 0 END) as credit_vat")
            ->get()
            ->keyBy(fn ($row) => (string) $row->vat_category);

        $standard = $this->vatBucket($rows->get(VatCategory::Standard->value));
        $zero = $this->vatBucket($rows->get(VatCategory::Zero->value));
        $exempt = $this->vatBucket($rows->get(VatCategory::Exempt->value));

        $totalTaxable = $standard['amount'] + $zero['amount'] + $exempt['amount'];
        $totalAdjustments = $standard['adjustments'] + $zero['adjustments'] + $exempt['adjustments'];
        $totalVat = $standard['vat'] + $zero['vat'] + $exempt['vat'];

        $input = $this->purchaseInputVat($subscriber->id, $branchIds, $period['from'], $period['to']);
        $salesVat = (int) $rows->sum(fn ($row) => (int) ($row->sales_vat ?? 0));
        $returnsTaxable = (int) $rows->sum(fn ($row) => (int) ($row->credit_taxable ?? 0));
        $returnsVat = (int) $rows->sum(fn ($row) => (int) ($row->credit_vat ?? 0));
        $netTaxable = $totalTaxable - $returnsTaxable;
        $netVat = $salesVat - $returnsVat;
        $payable = $netVat - $input['total'];

        return [
            'note' => 'Output VAT from sales. Input VAT includes posted purchase invoices in the period.',
            'totals' => [
                'sales_taxable' => $totalTaxable,
                'sales_vat' => $salesVat,
                'returns_taxable' => $returnsTaxable,
                'returns_vat' => $returnsVat,
                'net_taxable' => $netTaxable,
                'net_vat' => $netVat,
                'input' => $input,
                'payable' => $payable,
            ],
            'summary' => [
                [
                    'code' => '1',
                    'label' => 'المبيعات الخاضعة للنسبة الأساسية 15%',
                    'amount' => $standard['amount'],
                    'adjustments' => $standard['adjustments'],
                    'vat' => $standard['vat'],
                ],
                [
                    'code' => '3',
                    'label' => 'المبيعات المحلية الخاضعة للنسبة الصفرية',
                    'amount' => $zero['amount'],
                    'adjustments' => $zero['adjustments'],
                    'vat' => $zero['vat'],
                ],
                [
                    'code' => '5',
                    'label' => 'المبيعات المعفاة',
                    'amount' => $exempt['amount'],
                    'adjustments' => $exempt['adjustments'],
                    'vat' => $exempt['vat'],
                ],
                [
                    'code' => '6',
                    'label' => 'إجمالي المبيعات',
                    'amount' => $totalTaxable,
                    'adjustments' => $totalAdjustments,
                    'vat' => $totalVat,
                ],
            ],
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function staffReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $sales = DB::table('invoices as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.cashier_id')
            ->leftJoin('branches as b', 'b.id', '=', 'u.default_branch_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->where('i.type', InvoiceType::Sale->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('i.cashier_id', 'u.name', 'b.name')
            ->selectRaw('i.cashier_id')
            ->selectRaw('u.name as cashier_name')
            ->selectRaw('b.name as branch_name')
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('SUM(i.total) as sales_total')
            ->selectRaw('SUM(i.discount) as discount_total')
            ->selectRaw('SUM(i.gross) as gross_total')
            ->get()
            ->keyBy(fn ($row) => (string) ($row->cashier_id ?? '0'));

        $returns = DB::table('invoices')
            ->where('subscriber_id', $subscriber->id)
            ->where('type', InvoiceType::Credit->value)
            ->whereBetween('issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->groupBy('cashier_id')
            ->selectRaw('cashier_id')
            ->selectRaw('COUNT(*) as return_count')
            ->pluck('return_count', 'cashier_id');

        $rows = $sales->map(function ($row) use ($returns): array {
            $gross = (int) $row->gross_total;
            $discount = (int) $row->discount_total;
            $avgDiscountPct = $gross > 0 ? round(($discount / $gross) * 100, 1) : 0.0;
            $cashierId = $row->cashier_id;

            return [
                'cashier_id' => $cashierId !== null ? (int) $cashierId : null,
                'name' => $row->cashier_name ?? 'غير محدد',
                'branch' => $row->branch_name,
                'invoice_count' => (int) $row->invoice_count,
                'sales_total' => (int) $row->sales_total,
                'avg_discount_pct' => $avgDiscountPct,
                'return_count' => (int) ($returns[$cashierId] ?? 0),
            ];
        })->sortByDesc('sales_total')->values()->all();

        return ['staff' => $rows];
    }

    /**
     * Commission per salesperson from the rate frozen on each invoice; credit notes deduct, debit notes add.
     *
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function commissionsReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $base = fn () => DB::table('invoices as i')
            ->where('i.subscriber_id', $subscriber->id)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds));

        $credit = InvoiceType::Credit->value;
        $debit = InvoiceType::Debit->value;
        $sale = InvoiceType::Sale->value;

        $grouped = $base()
            ->whereNotNull('i.salesperson_id')
            ->whereIn('i.type', [$sale, $credit, $debit])
            ->leftJoin('users as u', 'u.id', '=', 'i.salesperson_id')
            ->leftJoin('branches as b', 'b.id', '=', 'u.default_branch_id')
            ->groupBy('i.salesperson_id', 'u.name', 'u.commission_rate', 'b.name')
            ->selectRaw('i.salesperson_id')
            ->selectRaw('u.name as salesperson_name')
            ->selectRaw('u.commission_rate as current_rate')
            ->selectRaw('b.name as branch_name')
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN 1 ELSE 0 END) as invoice_count', [$sale])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN 1 ELSE 0 END) as return_count', [$credit])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN i.taxable ELSE 0 END) as sales_net', [$sale])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN i.taxable ELSE 0 END) as debits_net', [$debit])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN i.taxable ELSE 0 END) as returns_net', [$credit])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN i.commission_amount ELSE 0 END) as sales_commission', [$sale])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN i.commission_amount ELSE 0 END) as debits_commission', [$debit])
            ->selectRaw('SUM(CASE WHEN i.type = ? THEN i.commission_amount ELSE 0 END) as returns_commission', [$credit])
            ->get();

        $rows = $grouped->map(function ($row): array {
            $salesNet = (int) $row->sales_net + (int) $row->debits_net;
            $salesCommission = (int) $row->sales_commission + (int) $row->debits_commission;
            $returnsNet = (int) $row->returns_net;
            $returnsCommission = (int) $row->returns_commission;

            return [
                'salesperson_id' => (int) $row->salesperson_id,
                'name' => $row->salesperson_name ?? 'غير محدد',
                'branch' => $row->branch_name,
                'current_rate' => (float) ($row->current_rate ?? 0),
                'invoice_count' => (int) $row->invoice_count,
                'return_count' => (int) $row->return_count,
                'sales_net' => $salesNet,
                'returns_net' => $returnsNet,
                'net_sales' => $salesNet - $returnsNet,
                'sales_commission' => $salesCommission,
                'returns_commission' => $returnsCommission,
                'commission' => $salesCommission - $returnsCommission,
            ];
        })->sortByDesc('commission')->values();

        $uncommissioned = $base()
            ->whereNull('i.salesperson_id')
            ->where('i.type', $sale)
            ->selectRaw('COUNT(*) as invoice_count')
            ->selectRaw('COALESCE(SUM(i.taxable), 0) as sales_net')
            ->first();

        return [
            'commissions' => $rows->all(),
            'totals' => [
                'invoice_count' => (int) $rows->sum('invoice_count'),
                'net_sales' => (int) $rows->sum('net_sales'),
                'sales_commission' => (int) $rows->sum('sales_commission'),
                'returns_commission' => (int) $rows->sum('returns_commission'),
                'commission' => (int) $rows->sum('commission'),
            ],
            'uncommissioned_sales' => [
                'invoice_count' => (int) ($uncommissioned->invoice_count ?? 0),
                'sales_net' => (int) ($uncommissioned->sales_net ?? 0),
            ],
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function stockReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $stockQuery = DB::table('stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.subscriber_id', $subscriber->id)
            ->where('p.track_stock', true)
            ->whereNull('p.archived_at')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('s.branch_id', $branchIds));

        $valuation = (int) (clone $stockQuery)->selectRaw('COALESCE(SUM(s.qty * s.avg_cost), 0) as v')->value('v');
        $activeSkus = (int) (clone $stockQuery)->selectRaw('COUNT(DISTINCT s.product_id) as c')->value('c');

        $lowStock = (clone $stockQuery)
            ->whereColumn('s.qty', '<=', 'p.min_stock')
            ->select([
                'p.id as product_id',
                'p.name',
                'p.sku',
                's.branch_id',
                's.qty',
                'p.min_stock',
            ])
            ->orderBy('s.qty')
            ->limit(50)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => (int) $row->product_id,
                'name' => $row->name,
                'sku' => $row->sku,
                'branch_id' => (int) $row->branch_id,
                'qty' => (int) $row->qty,
                'min_stock' => (int) $row->min_stock,
            ])
            ->all();

        $cutoff = $period['to']->copy()->subDays(90);
        $movedProductIds = DB::table('stock_movements')
            ->where('subscriber_id', $subscriber->id)
            ->where('created_at', '>=', BusinessTime::utc($cutoff))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->distinct()
            ->pluck('product_id');

        $deadStock = (clone $stockQuery)
            ->where('s.qty', '>', 0)
            ->when($movedProductIds->isNotEmpty(), fn ($q) => $q->whereNotIn('s.product_id', $movedProductIds))
            ->selectRaw('p.id as product_id, p.name, p.sku, SUM(s.qty) as qty, SUM(s.qty * s.avg_cost) as value')
            ->groupBy('p.id', 'p.name', 'p.sku')
            ->orderByDesc('value')
            ->limit(50)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => (int) $row->product_id,
                'name' => $row->name,
                'sku' => $row->sku,
                'qty' => (int) $row->qty,
                'value' => (int) $row->value,
            ])
            ->all();

        $deadValue = array_sum(array_column($deadStock, 'value'));

        return [
            'kpis' => [
                'valuation_cost' => $valuation,
                'active_skus' => $activeSkus,
                'low_stock_count' => count($lowStock),
                'dead_stock_count' => count($deadStock),
                'dead_stock_value' => $deadValue,
                'dead_stock_days' => 90,
            ],
            'low_stock' => $lowStock,
            'dead_stock' => $deadStock,
            'as_of' => $period['to']->toIso8601String(),
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function salesByCategory(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): array
    {
        $rows = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->leftJoin('products as p', 'p.id', '=', 'il.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->where('i.subscriber_id', $subscriberId)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('pc.id', 'pc.slug', 'pc.name', 'pc.name_ar')
            ->selectRaw('pc.id as category_id')
            ->selectRaw('pc.slug as category_slug')
            ->selectRaw('COALESCE(pc.name_ar, pc.name, ?) as category_name', ['غير مصنف'])
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.taxable ELSE -il.taxable END) as taxable")
            ->orderByDesc('taxable')
            ->get();

        $total = max(0, (int) $rows->sum(fn ($row) => (int) $row->taxable));

        return $rows->map(function ($row) use ($total): array {
            $taxable = (int) $row->taxable;

            return [
                'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                'slug' => $row->category_slug,
                'name' => $row->category_name,
                'taxable' => $taxable,
                'share_pct' => $total > 0 ? round(($taxable / $total) * 100) : 0,
            ];
        })->values()->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function topProducts(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to, int $limit = 10): array
    {
        $rows = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->leftJoin('products as p', 'p.id', '=', 'il.product_id')
            ->where('i.subscriber_id', $subscriberId)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('il.product_id', 'il.name', 'p.cost')
            ->selectRaw('il.product_id')
            ->selectRaw('il.name')
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.qty ELSE -il.qty END) as qty")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.taxable ELSE -il.taxable END) as sales")
            ->selectRaw('COALESCE(p.cost, 0) as unit_cost')
            ->havingRaw('SUM(CASE WHEN i.type = \'sale\' THEN il.taxable ELSE -il.taxable END) > 0')
            ->orderByDesc('sales')
            ->limit($limit)
            ->get();

        return $rows->map(function ($row): array {
            $sales = (int) $row->sales;
            $qty = (int) $row->qty;
            $cost = (int) $row->unit_cost * max(0, $qty);
            $marginPct = $sales > 0 ? (int) round((($sales - $cost) / $sales) * 100) : null;

            return [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => $row->name,
                'qty' => $qty,
                'sales' => $sales,
                'margin_pct' => $marginPct,
            ];
        })->values()->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{count: int, avg_days: float|null}
     */
    private function deliveredOrdersStats(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): array
    {
        $query = DB::table('orders')
            ->where('subscriber_id', $subscriberId)
            ->where('stage', OrderStage::Delivered->value)
            ->whereBetween('delivered_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds));

        $count = (int) (clone $query)->count();

        $timed = (clone $query)
            ->whereNotNull('created_at')
            ->whereNotNull('delivered_at')
            ->get(['created_at', 'delivered_at']);

        $avgDays = null;
        if ($timed->isNotEmpty()) {
            $avgDays = round($timed->avg(function ($row): float {
                return Carbon::parse($row->created_at)->diffInDays(Carbon::parse($row->delivered_at));
            }), 1);
        }

        return [
            'count' => $count,
            'avg_days' => $avgDays,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function invoiceSum(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to, string $column): int
    {
        $sales = (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', InvoiceType::Sale->value)
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->sum($column);

        $credits = (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', InvoiceType::Credit->value)
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->sum($column);

        return $sales - $credits;
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function invoiceCount(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to, string $type): int
    {
        return (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', $type)
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->count();
    }

    /**
     * @return array{amount: int, adjustments: int, vat: int}
     */
    private function vatBucket(mixed $row): array
    {
        $salesTaxable = (int) ($row->sales_taxable ?? 0);
        $creditTaxable = (int) ($row->credit_taxable ?? 0);
        $salesVat = (int) ($row->sales_vat ?? 0);
        $creditVat = (int) ($row->credit_vat ?? 0);

        return [
            'amount' => $salesTaxable,
            'adjustments' => -1 * $creditTaxable,
            'vat' => $salesVat - $creditVat,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function branchesReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $rows = DB::table('invoices as i')
            ->join('branches as b', 'b.id', '=', 'i.branch_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('i.branch_id', 'b.code', 'b.name')
            ->selectRaw('i.branch_id')
            ->selectRaw('b.code as branch_code')
            ->selectRaw('b.name as branch_name')
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN 1 ELSE 0 END) as invoices")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN i.total ELSE 0 END) as sales")
            ->selectRaw("SUM(CASE WHEN i.type = 'credit' THEN i.total ELSE 0 END) as returns")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN i.vat ELSE -i.vat END) as tax")
            ->orderByDesc('sales')
            ->get()
            ->map(fn ($row): array => [
                'branch_id' => (int) $row->branch_id,
                'code' => $row->branch_code,
                'name' => $row->branch_name,
                'invoices' => (int) $row->invoices,
                'sales' => (int) $row->sales,
                'returns' => (int) $row->returns,
                'tax' => (int) $row->tax,
                'net' => (int) $row->sales - (int) $row->returns,
            ])
            ->all();

        return ['branches' => $rows];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function paymentsReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $payments = DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriber->id)
            ->where('p.status', PaymentStatus::Captured->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('p.method')
            ->selectRaw('p.method')
            ->selectRaw('COUNT(DISTINCT p.invoice_id) as invoices')
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN p.amount ELSE 0 END) as received")
            ->selectRaw("SUM(CASE WHEN i.type = 'credit' THEN p.amount ELSE 0 END) as refunded")
            ->get()
            ->map(function ($row): array {
                $received = (int) $row->received;
                $refunded = (int) $row->refunded;

                return [
                    'method' => $row->method,
                    'invoices' => (int) $row->invoices,
                    'received' => $received,
                    'refunded' => $refunded,
                    'net' => $received - $refunded,
                ];
            })
            ->sortByDesc('net')
            ->values()
            ->all();

        $receivables = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.subscriber_id', $subscriber->id)
            ->whereNotIn('o.stage', [OrderStage::Delivered->value, OrderStage::Cancelled->value])
            ->whereRaw('(o.total - o.deposit - o.insurance_share) > 0')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('o.branch_id', $branchIds))
            ->orderBy('o.due_at')
            ->limit(100)
            ->get([
                'o.id',
                'o.number',
                'o.stage',
                'o.due_at',
                'o.total',
                'o.deposit',
                'o.insurance_share',
                'c.name as customer_name',
                'b.name as branch_name',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => $row->number,
                'status' => $row->stage,
                'due_date' => $row->due_at,
                'customer' => $row->customer_name,
                'branch' => $row->branch_name,
                'balance' => max(0, (int) $row->total - (int) $row->deposit - (int) $row->insurance_share),
            ])
            ->all();

        return [
            'payments' => $payments,
            'collections' => $payments,
            'receivables' => $receivables,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function productsReport(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to, int $limit = 100): array
    {
        return DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->leftJoin('products as p', 'p.id', '=', 'il.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->where('i.subscriber_id', $subscriberId)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('il.product_id', 'il.name', 'pc.name', 'pc.name_ar')
            ->selectRaw('il.product_id')
            ->selectRaw('il.name')
            ->selectRaw('COALESCE(pc.name_ar, pc.name, ?) as category', ['غير مصنف'])
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.qty ELSE 0 END) as sold")
            ->selectRaw("SUM(CASE WHEN i.type = 'credit' THEN il.qty ELSE 0 END) as returned")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.taxable ELSE -il.taxable END) as revenue")
            ->havingRaw("SUM(CASE WHEN i.type = 'sale' THEN il.qty ELSE 0 END) > 0")
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => $row->name,
                'category' => $row->category,
                'sold' => (int) $row->sold,
                'returned' => (int) $row->returned,
                'revenue' => (int) $row->revenue,
            ])
            ->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function insuranceReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $insurers = DB::table('claims as c')
            ->leftJoin('insurers as ins', 'ins.id', '=', 'c.insurer_id')
            ->where('c.subscriber_id', $subscriber->id)
            ->whereBetween('c.created_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('c.branch_id', $branchIds))
            ->groupBy('c.insurer_id', 'ins.name', 'ins.name_ar')
            ->selectRaw('c.insurer_id')
            ->selectRaw('COALESCE(ins.name_ar, ins.name) as insurer_name')
            ->selectRaw('COUNT(*) as claims')
            ->selectRaw('SUM(c.amount) as claimed')
            ->selectRaw('SUM(COALESCE(c.approved_amount, 0)) as approved')
            ->orderByDesc('claimed')
            ->get()
            ->map(fn ($row): array => [
                'insurer_id' => $row->insurer_id !== null ? (int) $row->insurer_id : null,
                'name' => $row->insurer_name ?? 'غير محدد',
                'claims' => (int) $row->claims,
                'claimed' => (int) $row->claimed,
                'approved' => (int) $row->approved,
            ])
            ->all();

        $customerStatements = DB::table('invoices as i')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->groupBy('i.customer_id', 'c.name')
            ->selectRaw('i.customer_id')
            ->selectRaw("COALESCE(c.name, 'عميل نقدي') as customer_name")
            ->selectRaw('COUNT(*) as documents')
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN i.total ELSE -i.total END) as net_total")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN (i.total - i.insurance_share) ELSE -(i.total - i.insurance_share) END) as customer_share")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN i.insurance_share ELSE -i.insurance_share END) as insurer_share")
            ->orderByDesc('net_total')
            ->limit(100)
            ->get()
            ->map(fn ($row): array => [
                'customer_id' => $row->customer_id !== null ? (int) $row->customer_id : null,
                'name' => $row->customer_name,
                'documents' => (int) $row->documents,
                'net_total' => (int) $row->net_total,
                'customer_share' => (int) $row->customer_share,
                'insurer_share' => (int) $row->insurer_share,
            ])
            ->all();

        return [
            'insurers' => $insurers,
            'customer_statements' => $customerStatements,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function movementsReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $rows = DB::table('stock_movements as sm')
            ->join('products as p', 'p.id', '=', 'sm.product_id')
            ->leftJoin('branches as b', 'b.id', '=', 'sm.branch_id')
            ->where('sm.subscriber_id', $subscriber->id)
            ->whereBetween('sm.created_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('sm.branch_id', $branchIds))
            ->orderByDesc('sm.created_at')
            ->orderByDesc('sm.id')
            ->limit(500)
            ->get([
                'sm.id',
                'sm.created_at',
                'sm.type',
                'sm.qty',
                'sm.unit_cost',
                'sm.branch_id',
                'b.name as branch_name',
                'p.name as product_name',
                'p.sku',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'created_at' => Carbon::parse($row->created_at)->timezone(self::TIMEZONE)->toIso8601String(),
                'type' => $row->type,
                'branch_id' => (int) $row->branch_id,
                'branch' => $row->branch_name,
                'product' => $row->product_name,
                'sku' => $row->sku,
                'delta' => (int) $row->qty,
                'unit_cost' => $row->unit_cost !== null ? (int) $row->unit_cost : null,
            ])
            ->all();

        return ['movements' => $rows];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function asOfReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $rows = DB::table('stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->leftJoin('branches as b', 'b.id', '=', 's.branch_id')
            ->where('s.subscriber_id', $subscriber->id)
            ->where('p.track_stock', true)
            ->whereNull('p.archived_at')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('s.branch_id', $branchIds))
            ->orderBy('p.name')
            ->limit(1000)
            ->get([
                'p.id as product_id',
                'p.name',
                'p.sku',
                's.branch_id',
                'b.name as branch_name',
                's.qty',
                's.avg_cost',
            ])
            ->map(function ($row): array {
                $qty = (int) $row->qty;
                $unitCost = (int) $row->avg_cost;

                return [
                    'product_id' => (int) $row->product_id,
                    'name' => $row->name,
                    'sku' => $row->sku,
                    'branch_id' => (int) $row->branch_id,
                    'branch' => $row->branch_name,
                    'stock' => $qty,
                    'unit_cost' => $unitCost,
                    'cost_value' => $qty * $unitCost,
                ];
            })
            ->all();

        return [
            'as_of' => $rows,
            'as_of_date' => $period['to']->toDateString(),
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function ordersReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $rows = DB::table('orders as o')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.cashier_id')
            ->where('o.subscriber_id', $subscriber->id)
            ->whereBetween('o.created_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('o.branch_id', $branchIds))
            ->orderByDesc('o.created_at')
            ->limit(200)
            ->get([
                'o.id',
                'o.number',
                'o.stage',
                'o.due_at',
                'o.created_at',
                'o.total',
                'o.deposit',
                'o.insurance_share',
                'c.name as customer_name',
                'b.name as branch_name',
                'u.name as cashier_name',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => $row->number,
                'status' => $row->stage,
                'due_date' => $row->due_at,
                'created_at' => Carbon::parse($row->created_at)->timezone(self::TIMEZONE)->toIso8601String(),
                'cashier' => $row->cashier_name,
                'customer' => $row->customer_name,
                'branch' => $row->branch_name,
                'total' => (int) $row->total,
                'balance' => max(0, (int) $row->total - (int) $row->deposit - (int) $row->insurance_share),
            ])
            ->all();

        $byStage = DB::table('orders')
            ->where('subscriber_id', $subscriber->id)
            ->whereBetween('created_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->groupBy('stage')
            ->selectRaw('stage, COUNT(*) as count')
            ->pluck('count', 'stage')
            ->map(fn ($count) => (int) $count)
            ->all();

        return [
            'orders' => $rows,
            'by_stage' => $byStage,
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     * @return array<string, mixed>
     */
    private function costsReport(Subscriber $subscriber, ?array $branchIds, array $period): array
    {
        $netSalesExVat = $this->invoiceSum($subscriber->id, $branchIds, $period['from'], $period['to'], 'taxable');

        $saleCosts = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->where('i.type', InvoiceType::Sale->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->whereNotNull('il.unit_cost')
            ->selectRaw('COALESCE(SUM(il.unit_cost * il.qty), 0) as cost')
            ->selectRaw('COUNT(*) as lines_with_cost')
            ->first();

        $missingCostLines = (int) DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->where('i.type', InvoiceType::Sale->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->whereNull('il.unit_cost')
            ->count();

        $restockedCost = (int) DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->where('i.type', InvoiceType::Credit->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->where('il.restocked', true)
            ->whereNotNull('il.unit_cost')
            ->selectRaw('COALESCE(SUM(il.unit_cost * il.qty), 0) as cost')
            ->value('cost');

        $damagedCost = (int) DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->where('i.type', InvoiceType::Credit->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->where(function ($q): void {
                $q->where('il.restocked', false)->orWhereNull('il.restocked');
            })
            ->whereNotNull('il.unit_cost')
            ->selectRaw('COALESCE(SUM(il.unit_cost * il.qty), 0) as cost')
            ->value('cost');

        $cogs = (int) ($saleCosts->cost ?? 0);
        $saleCostNet = $cogs - $restockedCost;
        $grossProfit = $netSalesExVat - $saleCostNet - $damagedCost;
        $marginPct = $netSalesExVat > 0 ? round(($grossProfit / $netSalesExVat) * 100, 1) : null;

        $unknownStock = (int) DB::table('stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.subscriber_id', $subscriber->id)
            ->where('p.track_stock', true)
            ->whereNull('p.archived_at')
            ->where('s.qty', '>', 0)
            ->where(function ($q): void {
                $q->whereNull('s.avg_cost')->orWhere('s.avg_cost', '<=', 0);
            })
            ->when($branchIds !== null, fn ($q) => $q->whereIn('s.branch_id', $branchIds))
            ->count();

        $inventoryValue = (int) DB::table('stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.subscriber_id', $subscriber->id)
            ->where('p.track_stock', true)
            ->whereNull('p.archived_at')
            ->where('s.avg_cost', '>', 0)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('s.branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(s.qty * s.avg_cost), 0) as v')
            ->value('v');

        $insurerWriteoffs = $this->insurerWriteoffs($subscriber->id, $branchIds, $period['from'], $period['to']);
        $inventoryAdjustments = $this->inventoryAdjustmentCost($subscriber->id, $branchIds, $period['from'], $period['to']);
        $unknownAdjustments = $this->unknownAdjustmentCount($subscriber->id, $branchIds, $period['from'], $period['to']);

        $expenseTotals = $this->operatingExpenseTotals($subscriber->id, $branchIds, $period['from'], $period['to']);
        $operatingExpenses = $expenseTotals['amount'];
        $expensesTax = $expenseTotals['tax'];
        $journalTotals = app(JournalService::class)->profitTotals($subscriber->id, $branchIds, $period['from'], $period['to']);
        $journalExpenses = $journalTotals['expenses'];
        $journalIncome = $journalTotals['income'];

        $completeProfit = $missingCostLines === 0;
        $netProfit = $completeProfit
            ? $grossProfit - $operatingExpenses - $insurerWriteoffs + $inventoryAdjustments - ($journalExpenses - $journalIncome)
            : null;

        $lines = $this->profitLines($subscriber->id, $branchIds, $period['from'], $period['to']);

        $byCategory = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->leftJoin('products as p', 'p.id', '=', 'il.product_id')
            ->leftJoin('product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->whereNotNull('il.unit_cost')
            ->groupBy('pc.id', 'pc.slug', 'pc.name', 'pc.name_ar')
            ->selectRaw('pc.id as category_id')
            ->selectRaw('pc.slug as category_slug')
            ->selectRaw('COALESCE(pc.name_ar, pc.name, ?) as category_name', ['غير مصنف'])
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.taxable ELSE -il.taxable END) as sales")
            ->selectRaw("SUM(CASE WHEN i.type = 'sale' THEN il.unit_cost * il.qty WHEN i.type = 'credit' AND il.restocked = 1 THEN -(il.unit_cost * il.qty) WHEN i.type = 'credit' THEN il.unit_cost * il.qty ELSE 0 END) as cost")
            ->orderByDesc('sales')
            ->get()
            ->map(function ($row): array {
                $sales = (int) $row->sales;
                $cost = (int) $row->cost;
                $profit = $sales - $cost;

                return [
                    'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
                    'slug' => $row->category_slug,
                    'name' => $row->category_name,
                    'sales' => $sales,
                    'cost' => $cost,
                    'profit' => $profit,
                    'margin_pct' => $sales > 0 ? round(($profit / $sales) * 100, 1) : null,
                ];
            })
            ->all();

        $topProfitProducts = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriber->id)
            ->where('i.type', InvoiceType::Sale->value)
            ->whereBetween('i.issued_at', BusinessTime::between($period['from'], $period['to']))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->whereNotNull('il.unit_cost')
            ->groupBy('il.product_id', 'il.name')
            ->selectRaw('il.product_id')
            ->selectRaw('il.name')
            ->selectRaw('SUM(il.qty) as qty')
            ->selectRaw('SUM(il.taxable) as sales')
            ->selectRaw('SUM(il.unit_cost * il.qty) as cost')
            ->selectRaw('CASE WHEN SUM(il.qty) > 0 THEN ROUND(SUM(il.taxable) / SUM(il.qty)) ELSE 0 END as avg_sell')
            ->selectRaw('CASE WHEN SUM(il.qty) > 0 THEN ROUND(SUM(il.unit_cost * il.qty) / SUM(il.qty)) ELSE 0 END as avg_cost')
            ->orderByRaw('(SUM(il.taxable) - SUM(il.unit_cost * il.qty)) DESC')
            ->limit(20)
            ->get()
            ->map(function ($row): array {
                $sales = (int) $row->sales;
                $cost = (int) $row->cost;
                $profit = $sales - $cost;

                return [
                    'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                    'name' => $row->name,
                    'qty' => (int) $row->qty,
                    'avg_sell' => (int) $row->avg_sell,
                    'avg_cost' => (int) $row->avg_cost,
                    'profit' => $profit,
                    'margin_pct' => $sales > 0 ? round(($profit / $sales) * 100, 1) : null,
                ];
            })
            ->all();

        return [
            // Live /profits-compatible fields (halalas)
            'sales' => $netSalesExVat,
            'cost' => $saleCostNet,
            'damaged_cost' => $damagedCost,
            'profit' => $grossProfit,
            'operating_expenses' => $operatingExpenses,
            'expenses_tax' => $expensesTax,
            'insurer_writeoffs' => $insurerWriteoffs,
            'inventory_adjustments' => $inventoryAdjustments,
            'unknown_adjustments' => $unknownAdjustments,
            'journal_expenses' => $journalExpenses,
            'journal_income' => $journalIncome,
            'net_profit' => $netProfit,
            'complete_profit' => $completeProfit,
            'unknown_lines' => $missingCostLines,
            'unknown_stock' => $unknownStock,
            'inventory_value' => $unknownStock > 0 ? null : $inventoryValue,
            'lines' => $lines,
            'kpis' => [
                'net_sales_ex_vat' => $netSalesExVat,
                'cogs' => $saleCostNet + $damagedCost,
                'gross_profit' => $grossProfit,
                'margin_pct' => $marginPct,
                'net_profit' => $netProfit,
                'inventory_value' => $unknownStock > 0 ? null : $inventoryValue,
                'missing_cost_lines' => $missingCostLines,
                'unknown_stock' => $unknownStock,
                'complete_profit' => $completeProfit,
            ],
            'breakdown' => [
                'net_sales_ex_vat' => $netSalesExVat,
                'sale_cost' => $cogs,
                'restocked_cost' => $restockedCost,
                'damaged_cost' => $damagedCost,
                'gross_profit' => $grossProfit,
                'operating_expenses' => $operatingExpenses,
                'insurer_writeoffs' => $insurerWriteoffs,
                'inventory_adjustments' => $inventoryAdjustments,
                'journal_net' => $journalExpenses - $journalIncome,
                'net_profit' => $netProfit,
            ],
            'by_category' => $byCategory,
            'top_products' => $topProfitProducts,
            'note' => 'Net profit = gross profit − operating expenses − insurer write-offs ± inventory adjustments − net journal expenses. Sales without unit_cost are excluded from COGS and marked in unknown_lines.',
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array<string, mixed>>
     */
    private function profitLines(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to, int $limit = 500): array
    {
        return DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('i.subscriber_id', $subscriberId)
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('i.issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->orderByDesc('i.issued_at')
            ->orderBy('il.sort')
            ->limit($limit)
            ->get([
                'il.id',
                'il.product_id',
                'il.name',
                'il.qty',
                'il.unit_price',
                'il.unit_cost',
                'il.taxable',
                'il.discount',
                'il.restocked',
                'il.invoice_id',
                'i.number',
                'i.type',
                'i.branch_id',
            ])
            ->map(function ($row): array {
                $isCredit = $row->type === InvoiceType::Credit->value;
                $qty = (int) $row->qty;
                $unitCost = $row->unit_cost !== null ? (int) $row->unit_cost : null;
                $revenue = (int) $row->taxable * ($isCredit ? -1 : 1);
                $lineCost = $unitCost !== null ? $unitCost * $qty : null;
                $restocked = $isCredit ? (bool) $row->restocked : true;
                $cost = null;
                $damaged = 0;

                if ($lineCost !== null) {
                    if (! $isCredit) {
                        $cost = $lineCost;
                    } elseif ($restocked) {
                        $cost = -1 * $lineCost;
                    } else {
                        $damaged = $lineCost;
                        $cost = 0;
                    }
                }

                return [
                    'id' => (int) $row->id,
                    'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                    'name' => $row->name,
                    'quantity' => $isCredit ? -1 * $qty : $qty,
                    'price' => (int) $row->unit_price,
                    'unit_cost' => $unitCost,
                    'restock' => $restocked ? 1 : 0,
                    'invoice_id' => (int) $row->invoice_id,
                    'number' => $row->number,
                    'invoice_type' => $isCredit ? 'credit' : 'invoice',
                    'subtotal' => (int) $row->taxable + (int) $row->discount,
                    'discount' => (int) $row->discount,
                    'branch_id' => (int) $row->branch_id,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'damaged_cost' => $damaged,
                ];
            })
            ->all();
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function insurerWriteoffs(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): int
    {
        return (int) DB::table('claims as c')
            ->where('c.subscriber_id', $subscriberId)
            ->where('c.status', ClaimStatus::Rejected->value)
            ->whereBetween('c.decided_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('c.branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(CASE WHEN c.approved_amount IS NULL THEN c.amount WHEN c.amount > c.approved_amount THEN c.amount - c.approved_amount ELSE 0 END), 0) as total')
            ->value('total');
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function inventoryAdjustmentCost(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): int
    {
        // Deficit (negative qty) increases cost (+); surplus decreases cost (−). Returned as net signed amount.
        return (int) DB::table('stock_movements')
            ->where('subscriber_id', $subscriberId)
            ->whereIn('type', [StockMovementType::Adjustment->value, StockMovementType::Count->value])
            ->whereBetween('created_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->whereNotNull('unit_cost')
            ->selectRaw('COALESCE(SUM((-1 * qty) * unit_cost), 0) as total')
            ->value('total');
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function unknownAdjustmentCount(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): int
    {
        return (int) DB::table('stock_movements')
            ->where('subscriber_id', $subscriberId)
            ->whereIn('type', [StockMovementType::Adjustment->value, StockMovementType::Count->value])
            ->whereBetween('created_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->whereNull('unit_cost')
            ->count();
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array{from: Carbon, to: Carbon}  $period
     */
    private function exportProfitsCsv(Subscriber $subscriber, ?array $branchIds, array $period): StreamedResponse
    {
        $filename = sprintf(
            'opticflow-profits-%s-%s.csv',
            $period['from']->toDateString(),
            $period['to']->toDateString(),
        );

        $lines = $this->profitLines($subscriber->id, $branchIds, $period['from'], $period['to'], 5000);

        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'invoice_number',
                'invoice_type',
                'branch_id',
                'product_name',
                'quantity',
                'unit_price',
                'unit_cost',
                'revenue',
                'cost',
                'damaged_cost',
                'restock',
                'discount',
            ]);

            foreach ($lines as $line) {
                fputcsv($out, [
                    $line['number'],
                    $line['invoice_type'],
                    $line['branch_id'],
                    $line['name'],
                    $line['quantity'],
                    $line['price'],
                    $line['unit_cost'],
                    $line['revenue'],
                    $line['cost'],
                    $line['damaged_cost'],
                    $line['restock'],
                    $line['discount'],
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array{day: string, net: int, invoices: int}>
     */
    private function dailySales(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): array
    {
        $rows = DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->whereIn('type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->groupByRaw(BusinessTime::localDateSql('issued_at'))
            ->selectRaw(BusinessTime::localDateSql('issued_at').' as day')
            ->selectRaw("SUM(CASE WHEN type = 'sale' THEN total ELSE -total END) as net")
            ->selectRaw("SUM(CASE WHEN type = 'sale' THEN 1 ELSE 0 END) as invoices")
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $days = [];
        $cursor = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $row = $rows->get($key);
            $days[] = [
                'day' => $key,
                'net' => (int) ($row->net ?? 0),
                'invoices' => (int) ($row->invoices ?? 0),
            ];
            $cursor->addDay();
        }

        return $days;
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{purchases_taxable: int, purchases_vat: int, purchase_returns_taxable: int, purchase_returns_vat: int, total: int}
     */
    private function purchaseInputVat(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): array
    {
        $row = DB::table('purchase_invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('status', PurchaseInvoiceStatus::Posted->value)
            ->whereDate('invoice_date', '>=', $from->toDateString())
            ->whereDate('invoice_date', '<=', $to->toDateString())
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(subtotal - discount), 0) as taxable')
            ->selectRaw('COALESCE(SUM(vat), 0) as vat')
            ->first();

        $taxable = (int) ($row->taxable ?? 0);
        $vat = (int) ($row->vat ?? 0);

        $returns = DB::table('purchase_returns')
            ->where('subscriber_id', $subscriberId)
            ->whereDate('return_date', '>=', $from->toDateString())
            ->whereDate('return_date', '<=', $to->toDateString())
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(subtotal), 0) as taxable')
            ->selectRaw('COALESCE(SUM(vat), 0) as vat')
            ->first();

        $returnsVat = (int) ($returns->vat ?? 0);
        $expenses = $this->operatingExpenseTotals($subscriberId, $branchIds, $from, $to);

        return [
            'purchases_taxable' => $taxable,
            'purchases_vat' => $vat,
            'purchase_returns_taxable' => (int) ($returns->taxable ?? 0),
            'purchase_returns_vat' => $returnsVat,
            'expenses_taxable' => $expenses['amount'],
            'expenses_vat' => $expenses['tax'],
            'journal_vat' => 0,
            'total' => $vat - $returnsVat + $expenses['tax'],
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{amount: int, tax: int, total: int}
     */
    private function operatingExpenseTotals(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): array
    {
        $row = DB::table('expenses')
            ->where('subscriber_id', $subscriberId)
            ->whereDate('expense_date', '>=', $from->toDateString())
            ->whereDate('expense_date', '<=', $to->toDateString())
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->selectRaw('COALESCE(SUM(tax), 0) as tax')
            ->selectRaw('COALESCE(SUM(total), 0) as total')
            ->first();

        return [
            'amount' => (int) ($row->amount ?? 0),
            'tax' => (int) ($row->tax ?? 0),
            'total' => (int) ($row->total ?? 0),
        ];
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function invoiceSumForType(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to, string $type, string $column): int
    {
        return (int) DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('type', $type)
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->sum($column);
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    private function customerPaidSum(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): int
    {
        $salesPaid = (int) DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.status', PaymentStatus::Captured->value)
            ->where('i.type', InvoiceType::Sale->value)
            ->where('p.method', '!=', 'insurance')
            ->whereBetween('i.issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->sum('p.amount');

        $refunds = (int) DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.status', PaymentStatus::Captured->value)
            ->where('i.type', InvoiceType::Credit->value)
            ->whereBetween('i.issued_at', BusinessTime::between($from, $to))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->sum('p.amount');

        return $salesPaid - $refunds;
    }

    private function assertTabPermission(User $user, string $tab): void
    {
        if ($user->role_id === null) {
            return;
        }

        if ($tab === 'commissions') {
            if (! $user->hasPermission('reports.profit')) {
                abort(403, 'Missing report permission.');
            }

            return;
        }

        $permission = match ($tab) {
            'vat' => 'reports.vat',
            'staff' => 'reports.staff',
            'costs', 'profit', 'profits' => 'reports.profit',
            'insurance' => 'insurance.view',
            default => 'reports.sales',
        };

        if (! $user->hasPermission($permission) && ! $user->hasPermission('reports.sales')) {
            abort(403, 'Missing report permission.');
        }

        if (in_array($tab, ['costs', 'profit', 'profits'], true) && ! $user->hasPermission('reports.profit')) {
            abort(403, 'Missing reports.profit permission.');
        }

        if ($tab === 'vat' && ! $user->hasPermission('reports.vat') && ! $user->hasPermission('reports.sales')) {
            abort(403, 'Missing reports.vat permission.');
        }

        if ($tab === 'staff' && ! $user->hasPermission('reports.staff') && ! $user->hasPermission('reports.sales')) {
            abort(403, 'Missing reports.staff permission.');
        }
    }

    /**
     * @param  array{preset?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{preset: string, from: Carbon, to: Carbon, previous_from: Carbon, previous_to: Carbon, label: string}
     */
    private function resolvePeriod(array $filters): array
    {
        $now = now(self::TIMEZONE);
        $preset = (string) ($filters['preset'] ?? 'month');

        if ($preset === 'week') {
            $preset = '7d';
        }

        if (filled($filters['from'] ?? null) || filled($filters['to'] ?? null) || $preset === 'custom') {
            if (! filled($filters['from'] ?? null) || ! filled($filters['to'] ?? null)) {
                throw ValidationException::withMessages([
                    'from' => ['Custom range requires from and to dates.'],
                ]);
            }

            $from = Carbon::parse((string) $filters['from'], self::TIMEZONE)->startOfDay();
            $to = Carbon::parse((string) $filters['to'], self::TIMEZONE)->endOfDay();

            if ($to->lt($from)) {
                throw ValidationException::withMessages([
                    'to' => ['The to date must be on or after from.'],
                ]);
            }

            $days = $from->diffInDays($to) + 1;
            $previousTo = $from->copy()->subSecond();
            $previousFrom = $previousTo->copy()->subDays($days - 1)->startOfDay();

            return [
                'preset' => 'custom',
                'from' => $from,
                'to' => $to,
                'previous_from' => $previousFrom,
                'previous_to' => $previousTo,
                'label' => $from->translatedFormat('j M Y').' – '.$to->translatedFormat('j M Y'),
            ];
        }

        [$from, $to, $label] = match ($preset) {
            'today' => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
                $now->translatedFormat('j F Y'),
            ],
            'yesterday' => [
                $now->copy()->subDay()->startOfDay(),
                $now->copy()->subDay()->endOfDay(),
                $now->copy()->subDay()->translatedFormat('j F Y'),
            ],
            '7d' => [
                $now->copy()->subDays(6)->startOfDay(),
                $now->copy()->endOfDay(),
                'آخر 7 أيام',
            ],
            'lastMonth' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $now->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(),
                $now->copy()->subMonthNoOverflow()->translatedFormat('F Y'),
            ],
            'quarter' => [
                $now->copy()->firstOfQuarter()->startOfDay(),
                $now->copy()->endOfDay(),
                'الربع '.$now->quarter.' '.$now->year,
            ],
            'lastQuarter' => [
                $now->copy()->subQuarterNoOverflow()->firstOfQuarter()->startOfDay(),
                $now->copy()->subQuarterNoOverflow()->lastOfQuarter()->endOfDay(),
                'الربع '.$now->copy()->subQuarterNoOverflow()->quarter.' '.$now->copy()->subQuarterNoOverflow()->year,
            ],
            'year' => [
                $now->copy()->startOfYear()->startOfDay(),
                $now->copy()->endOfDay(),
                (string) $now->year,
            ],
            default => [
                $now->copy()->startOfMonth()->startOfDay(),
                $now->copy()->endOfDay(),
                $now->translatedFormat('F Y'),
            ],
        };

        $days = $from->diffInDays($to) + 1;
        $previousTo = $from->copy()->subSecond();
        $previousFrom = $previousTo->copy()->subDays($days - 1)->startOfDay();

        $known = ['today', 'yesterday', '7d', 'month', 'lastMonth', 'quarter', 'lastQuarter', 'year'];

        return [
            'preset' => in_array($preset, $known, true) ? $preset : 'month',
            'from' => $from,
            'to' => $to,
            'previous_from' => $previousFrom,
            'previous_to' => $previousTo,
            'label' => $label,
        ];
    }

    /**
     * @return list<int>|null
     */
    private function allowedBranchIds(User $user, Subscriber $subscriber, ?int $requestedBranchId): ?array
    {
        $allowed = $user->visibleBranchIds();

        if ($requestedBranchId === null) {
            return $allowed;
        }

        $belongs = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($requestedBranchId)
            ->exists();

        if (! $belongs) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }

        if ($allowed !== null && ! in_array($requestedBranchId, $allowed, true)) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
            ]);
        }

        return [$requestedBranchId];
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
