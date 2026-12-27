<?php

namespace App\Services\Subscriber;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class SalesCommissionService
{
    /**
     * The salesperson credited with a sale: the cashier by default, or an active employee of the sale branch.
     */
    public function resolveSalesperson(User $cashier, int $branchId, ?int $salespersonId): User
    {
        if ($salespersonId === null || $salespersonId === $cashier->id) {
            return $cashier;
        }

        $salesperson = User::query()
            ->with('role')
            ->where('subscriber_id', $cashier->subscriber_id)
            ->where('is_active', true)
            ->find($salespersonId);

        if ($salesperson === null || ! $this->worksInBranch($salesperson, $branchId)) {
            throw ValidationException::withMessages([
                'salesperson_id' => ['The selected salesperson is not an active employee of this branch.'],
            ]);
        }

        return $salesperson;
    }

    /**
     * Commission is a percentage of net sales after discount and before VAT, rounded to the nearest halala.
     */
    public function amountFor(int $taxable, string|float|null $rate): int
    {
        $basisPoints = (int) round(((float) ($rate ?? 0)) * 100);

        if ($taxable <= 0 || $basisPoints <= 0) {
            return 0;
        }

        return intdiv($taxable * $basisPoints + 5000, 10000);
    }

    /**
     * Active employees who can be picked as the salesperson in the POS for a branch.
     *
     * @return Collection<int, User>
     */
    public function sellersForBranch(User $user, int $branchId): Collection
    {
        return User::query()
            ->with('role')
            ->where('subscriber_id', $user->subscriber_id)
            ->where('is_active', true)
            ->where(function (Builder $query) use ($branchId): void {
                $query->where('all_branches', true)
                    ->orWhereHas('role', fn (Builder $roleQuery) => $roleQuery->where('key', 'owner'))
                    ->orWhereHas('branches', fn (Builder $branchQuery) => $branchQuery
                        ->where('branches.id', $branchId)
                        ->where('branches.is_active', true))
                    ->orWhere(fn (Builder $fallback) => $fallback
                        ->whereDoesntHave('branches')
                        ->where('default_branch_id', $branchId));
            })
            ->orderBy('name')
            ->get();
    }

    private function worksInBranch(User $user, int $branchId): bool
    {
        return $user->hasAllBranchAccess() || in_array($branchId, $user->assignedBranchIds(), true);
    }
}
