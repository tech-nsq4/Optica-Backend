<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchService
{
    /**
     * @return Collection<int, Branch>
     */
    public function list(User $user): Collection
    {
        $subscriber = $this->subscriberOrFail($user);

        return Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('id')
            ->get();
    }

    public function show(User $user, Branch $branch): Branch
    {
        $this->assertOwnsBranch($user, $branch);

        return $branch;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Branch
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertWithinBranchLimit($subscriber);

        return DB::transaction(function () use ($subscriber, $data): Branch {
            return Branch::query()->create([
                'subscriber_id' => $subscriber->id,
                'code' => $this->nextBranchCode($subscriber),
                'name' => $data['name'],
                'phone' => $data['phone'] ?? null,
                'building_no' => $data['building_no'],
                'street' => $data['street'],
                'district' => $data['district'],
                'city' => $data['city'],
                'postal_code' => $data['postal_code'],
                'additional_no' => $data['additional_no'] ?? null,
                'opening_hours' => $data['opening_hours'] ?? null,
                'zatca_status' => 'not_linked',
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Branch $branch, array $data): Branch
    {
        $this->assertOwnsBranch($user, $branch);

        $branch->fill([
            'name' => $data['name'] ?? $branch->name,
            'phone' => array_key_exists('phone', $data) ? $data['phone'] : $branch->phone,
            'building_no' => $data['building_no'] ?? $branch->building_no,
            'street' => $data['street'] ?? $branch->street,
            'district' => $data['district'] ?? $branch->district,
            'city' => $data['city'] ?? $branch->city,
            'postal_code' => $data['postal_code'] ?? $branch->postal_code,
            'additional_no' => array_key_exists('additional_no', $data) ? $data['additional_no'] : $branch->additional_no,
            'opening_hours' => array_key_exists('opening_hours', $data) ? $data['opening_hours'] : $branch->opening_hours,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $branch->is_active,
        ])->save();

        return $branch->fresh() ?? $branch;
    }

    private function nextBranchCode(Subscriber $subscriber): string
    {
        $existing = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->withTrashed()
            ->pluck('code');

        $n = 1;
        while ($existing->contains('B'.$n)) {
            $n++;
        }

        return 'B'.$n;
    }

    private function assertWithinBranchLimit(Subscriber $subscriber): void
    {
        $subscription = $subscriber->subscription()->with('plan')->first();
        $limit = $subscription?->plan?->branch_limit;

        if ($limit === null) {
            return;
        }

        $count = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('is_active', true)
            ->count();

        if ($count >= (int) $limit) {
            throw ValidationException::withMessages([
                'branch' => ['Branch limit reached for the current plan ('.$limit.').'],
            ]);
        }
    }

    private function assertOwnsBranch(User $user, Branch $branch): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $branch->subscriber_id !== (int) $subscriber->id) {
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
