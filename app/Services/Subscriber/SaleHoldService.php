<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\SaleHold;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class SaleHoldService
{
    /**
     * @param  array{branch_id?: int|null}  $filters
     * @return Collection<int, SaleHold>
     */
    public function list(User $user, array $filters = []): Collection
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = SaleHold::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('cashier_id', $user->id)
            ->orderByDesc('id');

        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): SaleHold
    {
        $subscriber = $this->subscriberOrFail($user);
        $branch = $this->branchForSubscriber($subscriber, (int) $data['branch_id']);

        $prescriptionId = filled($data['prescription_id'] ?? null) ? (int) $data['prescription_id'] : null;

        if ($prescriptionId !== null) {
            $existing = SaleHold::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('prescription_id', $prescriptionId)
                ->first();

            if ($existing !== null) {
                $existing->forceFill([
                    'branch_id' => $branch->id,
                    'cashier_id' => $user->id,
                    'label' => $data['label'] ?? $existing->label,
                    'payload' => $data['payload'],
                ])->save();

                return $existing->fresh();
            }
        }

        return SaleHold::query()->create([
            'subscriber_id' => $subscriber->id,
            'branch_id' => $branch->id,
            'cashier_id' => $user->id,
            'prescription_id' => $prescriptionId,
            'label' => $data['label'] ?? null,
            'payload' => $data['payload'],
        ]);
    }

    public function delete(User $user, SaleHold $hold): void
    {
        $this->assertOwns($user, $hold);
        $hold->delete();
    }

    private function assertOwns(User $user, SaleHold $hold): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if (
            (int) $hold->subscriber_id !== (int) $subscriber->id
            || (int) $hold->cashier_id !== (int) $user->id
        ) {
            abort(404);
        }
    }

    private function branchForSubscriber(Subscriber $subscriber, int $branchId): Branch
    {
        $branch = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->where('is_active', true)
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }

        return $branch;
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
