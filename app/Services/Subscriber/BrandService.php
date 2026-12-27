<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Brand;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class BrandService
{
    /**
     * @param  array{q?: string|null, active_only?: bool|null}  $filters
     * @return Collection<int, Brand>
     */
    public function list(User $user, array $filters = []): Collection
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Brand::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('name')
            ->orderBy('id');

        if (($filters['active_only'] ?? false) === true) {
            $query->where('is_active', true);
        }

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where('name', 'like', "%{$q}%");
        }

        return $query->get();
    }

    public function show(User $user, Brand $brand): Brand
    {
        $this->assertOwns($user, $brand);

        return $brand;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Brand
    {
        $subscriber = $this->subscriberOrFail($user);

        return Brand::query()->create([
            'subscriber_id' => $subscriber->id,
            'name' => trim((string) $data['name']),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Brand $brand, array $data): Brand
    {
        $this->assertOwns($user, $brand);

        if (array_key_exists('name', $data)) {
            $brand->name = trim((string) $data['name']);
        }

        if (array_key_exists('is_active', $data)) {
            $brand->is_active = (bool) $data['is_active'];
        }

        $brand->save();

        return $brand->fresh() ?? $brand;
    }

    public function delete(User $user, Brand $brand): void
    {
        $this->assertOwns($user, $brand);

        if ($brand->products()->exists()) {
            throw ValidationException::withMessages([
                'brand' => ['Brand has products and cannot be deleted.'],
            ]);
        }

        $brand->delete();
    }

    private function assertOwns(User $user, Brand $brand): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $brand->subscriber_id !== (int) $subscriber->id) {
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
