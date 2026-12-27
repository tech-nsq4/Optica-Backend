<?php

namespace App\Services\Admin;

use App\Actions\Admin\CreateSubscriptionInvoicePaymentLinkAction;
use App\Actions\Admin\RetrySubscriptionInvoicePaymentAction;
use App\Enums\Admin\CouponDiscountType;
use App\Enums\Admin\SubscriptionInvoiceStatus;
use App\Models\Admin\Admin;
use App\Models\Admin\Coupon;
use App\Models\Admin\PlatformCredit;
use App\Models\Admin\SubscriptionInvoice;
use App\Models\Subscriber\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class BillingService
{
    public function __construct(
        private RetrySubscriptionInvoicePaymentAction $retrySubscriptionInvoicePaymentAction,
        private CreateSubscriptionInvoicePaymentLinkAction $createSubscriptionInvoicePaymentLinkAction,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $collected = (int) SubscriptionInvoice::query()
            ->where('status', SubscriptionInvoiceStatus::Paid)
            ->whereBetween('paid_at', [$monthStart, $monthEnd])
            ->sum('total_amount');

        $due = (int) SubscriptionInvoice::query()
            ->whereBetween('period_start', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->sum('total_amount');

        $renewalWindowEnd = now()->addDays(30);
        $pendingRenewalQuery = Subscription::query()
            ->whereNotNull('renews_at')
            ->whereBetween('renews_at', [now(), $renewalWindowEnd]);

        $pendingRenewalAmount = (int) (clone $pendingRenewalQuery)->sum('monthly_amount');
        $pendingRenewalSubscribers = (int) (clone $pendingRenewalQuery)->count();

        $failedCount = (int) SubscriptionInvoice::query()
            ->where('status', SubscriptionInvoiceStatus::Failed)
            ->count();

        $creditsGranted = (int) PlatformCredit::query()->sum('amount');

        return [
            'collected_this_month' => [
                'amount' => $collected,
                'due_amount' => $due,
                'currency' => 'SAR',
            ],
            'pending_renewals' => [
                'amount' => $pendingRenewalAmount,
                'subscribers_count' => $pendingRenewalSubscribers,
                'window_days' => 30,
                'currency' => 'SAR',
            ],
            'failed_payments_count' => $failedCount,
            'credits_granted' => [
                'amount' => $creditsGranted,
                'currency' => 'SAR',
            ],
        ];
    }

    /**
     * @param  array{per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, SubscriptionInvoice>
     */
    public function listInvoices(array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 25);

        return SubscriptionInvoice::query()
            ->with(['subscriber'])
            ->latest('id')
            ->paginate(max(1, min($perPage, 100)));
    }

    /**
     * @return Collection<int, SubscriptionInvoice>
     */
    public function listFailedPayments(): Collection
    {
        return SubscriptionInvoice::query()
            ->with(['subscriber'])
            ->where('status', SubscriptionInvoiceStatus::Failed)
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();
    }

    public function retryInvoice(SubscriptionInvoice $invoice): SubscriptionInvoice
    {
        return $this->retrySubscriptionInvoicePaymentAction->handle($invoice);
    }

    public function createPaymentLink(SubscriptionInvoice $invoice): SubscriptionInvoice
    {
        return $this->createSubscriptionInvoicePaymentLinkAction->handle($invoice);
    }

    /**
     * @return Collection<int, Coupon>
     */
    public function listCoupons(): Collection
    {
        return Coupon::query()
            ->latest('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCoupon(array $data, ?Admin $admin = null): Coupon
    {
        return Coupon::query()->create([
            'code' => Str::upper(trim((string) $data['code'])),
            'discount_type' => $data['discount_type'] ?? CouponDiscountType::Percent->value,
            'discount_value' => (int) $data['discount_value'],
            'duration' => $data['duration'],
            'usage_limit' => $data['usage_limit'] ?? null,
            'used_count' => 0,
            'starts_at' => isset($data['starts_at']) ? Carbon::parse($data['starts_at']) : now(),
            'ends_at' => isset($data['ends_at']) ? Carbon::parse($data['ends_at']) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_by_admin_id' => $admin?->id,
        ]);
    }
}
