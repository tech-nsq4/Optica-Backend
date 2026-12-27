<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\ClaimStatus;
use App\Enums\Subscriber\ClaimType;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What every insurer still owes: the pending insurance share of each invoice, aged from the invoice date.
 */
class InsuranceReceivableService
{
    private const TIMEZONE = 'Asia/Riyadh';

    /**
     * Upper bound in days of each bucket; the last bucket is open ended.
     *
     * @var array<string, int|null>
     */
    public const BUCKETS = [
        '0_30' => 30,
        '31_60' => 60,
        '61_90' => 90,
        '91_120' => 120,
        'over_120' => null,
    ];

    private const COLLECTABLE = [ClaimStatus::Submitted, ClaimStatus::Approved, ClaimStatus::PartiallyApproved];

    /**
     * @param  array{insurer_id?: int|null, branch_id?: int|null}  $filters
     * @return array{as_of: string, totals: array{invoices: int, amount: int, buckets: array<string, int>}, insurers: list<array<string, mixed>>, invoices: list<array<string, mixed>>}
     */
    public function aging(User $user, array $filters = []): array
    {
        $subscriberId = (int) $user->subscriber_id;
        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);
        $insurerId = filled($filters['insurer_id'] ?? null) ? (int) $filters['insurer_id'] : null;

        if ($subscriberId === 0) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        $today = Carbon::now(self::TIMEZONE)->startOfDay();

        $invoices = DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->leftJoin('branches as b', 'b.id', '=', 'i.branch_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'i.customer_id')
            ->leftJoin('claims as c', fn ($join) => $join->on('c.invoice_id', '=', 'i.id')->where('c.type', ClaimType::Claim->value))
            ->leftJoin('insurers as ins', 'ins.id', '=', 'c.insurer_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.method', PaymentMethod::Insurance->value)
            ->where('p.status', PaymentStatus::Pending->value)
            ->where('p.amount', '>', 0)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('i.branch_id', $branchIds))
            ->when($insurerId !== null, fn ($query) => $query->where('c.insurer_id', $insurerId))
            ->orderBy('i.issued_at')
            ->orderBy('i.id')
            ->get([
                'p.amount',
                'i.id as invoice_id',
                'i.number as invoice_number',
                'i.issued_at',
                'i.total as invoice_total',
                'i.branch_id',
                'b.name as branch_name',
                'cu.id as customer_id',
                'cu.name as customer_name',
                'c.id as claim_id',
                'c.number as claim_number',
                'c.status as claim_status',
                'c.submitted_at',
                'c.approved_amount',
                'c.insurer_id',
                DB::raw('COALESCE(ins.name_ar, ins.name) as insurer_name'),
            ])
            ->map(function (object $row) use ($today): array {
                $issuedOn = Carbon::parse($row->issued_at, 'UTC')->setTimezone(self::TIMEZONE)->startOfDay();
                $ageDays = max(0, (int) $issuedOn->diffInDays($today));
                $status = $row->claim_status !== null ? ClaimStatus::tryFrom((string) $row->claim_status) : null;

                return [
                    'invoice_id' => (int) $row->invoice_id,
                    'invoice_number' => (string) $row->invoice_number,
                    'issued_on' => $issuedOn->toDateString(),
                    'invoice_total' => (int) $row->invoice_total,
                    'branch' => ['id' => (int) $row->branch_id, 'name' => $row->branch_name],
                    'customer' => $row->customer_id !== null ? ['id' => (int) $row->customer_id, 'name' => $row->customer_name] : null,
                    'insurer' => ['id' => $row->insurer_id !== null ? (int) $row->insurer_id : null, 'name' => $row->insurer_name ?? 'غير محدد'],
                    'claim' => $row->claim_id === null ? null : [
                        'id' => (int) $row->claim_id,
                        'number' => (string) $row->claim_number,
                        'status' => $row->claim_status,
                        'submitted_at' => $row->submitted_at !== null ? Carbon::parse($row->submitted_at, 'UTC')->toIso8601String() : null,
                        'approved_amount' => $row->approved_amount !== null ? (int) $row->approved_amount : null,
                        'can_collect' => $status !== null && in_array($status, self::COLLECTABLE, true),
                        'can_write_off' => $status === ClaimStatus::Rejected
                            || ($status !== null && in_array($status, [ClaimStatus::Approved, ClaimStatus::PartiallyApproved], true)
                                && $row->approved_amount !== null && (int) $row->approved_amount < (int) $row->amount),
                    ],
                    'amount' => (int) $row->amount,
                    'age_days' => $ageDays,
                    'bucket' => $this->bucket($ageDays),
                ];
            })
            ->values();

        $insurers = $invoices
            ->groupBy(fn (array $invoice): string => (string) ($invoice['insurer']['id'] ?? 0))
            ->map(fn ($rows): array => [
                'insurer_id' => $rows->first()['insurer']['id'],
                'name' => $rows->first()['insurer']['name'],
                'invoices' => $rows->count(),
                'amount' => (int) $rows->sum('amount'),
                'buckets' => $this->bucketTotals($rows->all()),
                'oldest_days' => (int) $rows->max('age_days'),
            ])
            ->sortByDesc('amount')
            ->values()
            ->all();

        return [
            'as_of' => $today->toDateString(),
            'totals' => [
                'invoices' => $invoices->count(),
                'amount' => (int) $invoices->sum('amount'),
                'buckets' => $this->bucketTotals($invoices->all()),
            ],
            'insurers' => $insurers,
            'invoices' => $invoices->sortByDesc('age_days')->values()->all(),
        ];
    }

    private function bucket(int $ageDays): string
    {
        foreach (self::BUCKETS as $key => $upTo) {
            if ($upTo === null || $ageDays <= $upTo) {
                return $key;
            }
        }

        return 'over_120';
    }

    /**
     * @param  list<array{amount: int, bucket: string}>  $rows
     * @return array<string, int>
     */
    private function bucketTotals(array $rows): array
    {
        $totals = array_fill_keys(array_keys(self::BUCKETS), 0);

        foreach ($rows as $row) {
            $totals[$row['bucket']] += $row['amount'];
        }

        return $totals;
    }
}
