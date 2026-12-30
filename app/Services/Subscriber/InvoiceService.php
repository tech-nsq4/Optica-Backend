<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\ZatcaDocumentStatus;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    /**
     * @param  array{
     *     q?: string|null,
     *     type?: string|null,
     *     zatca?: string|null,
     *     from?: string|null,
     *     to?: string|null,
     *     branch_id?: int|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, Invoice>,
     *     page_totals: array{taxable: int, vat: int, total: int}
     * }
     */
    public function list(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Invoice::query()
            ->with(['customer', 'branch', 'order'])
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        $this->applyBranchScope($query, $user);
        $this->applyFilters($query, $filters);

        $perPage = (int) ($filters['per_page'] ?? 25);

        /** @var LengthAwarePaginator<int, Invoice> $paginator */
        $paginator = $query->paginate($perPage);

        $pageIds = $paginator->getCollection()->modelKeys();

        $totals = [
            'taxable' => 0,
            'vat' => 0,
            'total' => 0,
        ];

        if ($pageIds !== []) {
            $row = Invoice::query()
                ->whereIn('id', $pageIds)
                ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN -taxable ELSE taxable END), 0) as taxable_sum', [InvoiceType::Credit->value])
                ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN -vat ELSE vat END), 0) as vat_sum', [InvoiceType::Credit->value])
                ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN -total ELSE total END), 0) as total_sum', [InvoiceType::Credit->value])
                ->first();

            $totals = [
                'taxable' => (int) ($row->taxable_sum ?? 0),
                'vat' => (int) ($row->vat_sum ?? 0),
                'total' => (int) ($row->total_sum ?? 0),
            ];
        }

        return [
            'paginator' => $paginator,
            'page_totals' => $totals,
        ];
    }

    public function findForSubscriber(User $user, Invoice $invoice): Invoice
    {
        $this->assertOwns($user, $invoice);

        return $invoice->load([
            'customer',
            'branch',
            'lines.product',
            'payments',
            'order.lab',
            'cashier',
            'salesperson',
            'originalInvoice',
        ]);
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function creditNotes(User $user, Invoice $invoice): Collection
    {
        $this->assertOwns($user, $invoice);

        return $invoice->creditNotes()
            ->where('type', InvoiceType::Credit->value)
            ->with(['customer', 'branch'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  Builder<Invoice>  $query
     * @param  array{
     *     q?: string|null,
     *     type?: string|null,
     *     zatca?: string|null,
     *     from?: string|null,
     *     to?: string|null,
     *     branch_id?: int|null
     * }  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function (Builder $builder) use ($q): void {
                $builder->where('number', 'like', '%'.$q.'%')
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($q): void {
                        $customerQuery->where('name', 'like', '%'.$q.'%')
                            ->orWhere('phone', 'like', '%'.$q.'%');
                    });
            });
        }

        if (filled($filters['type'] ?? null)) {
            $query->where('type', (string) $filters['type']);
        }

        if (filled($filters['zatca'] ?? null)) {
            $zatca = (string) $filters['zatca'];

            if ($zatca === 'issue') {
                $query->whereIn('zatca_status', [
                    ZatcaDocumentStatus::Pending->value,
                    ZatcaDocumentStatus::Failed->value,
                ]);
            } else {
                $query->where('zatca_status', $zatca);
            }
        }

        if (filled($filters['from'] ?? null)) {
            $query->where('issued_at', '>=', BusinessTime::dayStart((string) $filters['from']));
        }

        if (filled($filters['to'] ?? null)) {
            $query->where('issued_at', '<=', BusinessTime::dayEnd((string) $filters['to']));
        }

        if (filled($filters['branch_id'] ?? null)) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }
    }

    /**
     * @param  Builder<Invoice>  $query
     */
    private function applyBranchScope(Builder $query, User $user): void
    {
        $branchIds = $user->visibleBranchIds();

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }
    }

    private function assertOwns(User $user, Invoice $invoice): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $invoice->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $user->canSeeBranch((int) $invoice->branch_id)) {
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
