<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class LabService
{
    public function ensureDefaults(Subscriber $subscriber): void
    {
        Lab::query()->firstOrCreate(
            [
                'subscriber_id' => $subscriber->id,
                'is_internal' => true,
            ],
            [
                'name' => 'المعمل الداخلي',
                'phone' => null,
                'email' => null,
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array{q?: string|null, active_only?: bool|null, internal_only?: bool|null}  $filters
     * @return Collection<int, Lab>
     */
    public function list(User $user, array $filters = []): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $query = Lab::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('is_internal')
            ->orderBy('name')
            ->orderBy('id');

        if (($filters['active_only'] ?? false) === true) {
            $query->where('is_active', true);
        }

        if (($filters['internal_only'] ?? false) === true) {
            $query->where('is_internal', true);
        }

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function ($builder) use ($q): void {
                $builder->where('name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            });
        }

        return $query->get();
    }

    /**
     * @return Collection<int, Lab>
     */
    public function listActive(User $user): Collection
    {
        return $this->list($user, ['active_only' => true]);
    }

    public function show(User $user, Lab $lab): Lab
    {
        $this->assertOwns($user, $lab);

        return $lab;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Lab
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        return Lab::query()->create([
            'subscriber_id' => $subscriber->id,
            'name' => trim((string) $data['name']),
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'is_internal' => (bool) ($data['is_internal'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Lab $lab, array $data): Lab
    {
        $this->assertOwns($user, $lab);

        if (array_key_exists('name', $data)) {
            $lab->name = trim((string) $data['name']);
        }

        if (array_key_exists('phone', $data)) {
            $lab->phone = $data['phone'];
        }

        if (array_key_exists('email', $data)) {
            $lab->email = $data['email'];
        }

        if (array_key_exists('is_internal', $data)) {
            $lab->is_internal = (bool) $data['is_internal'];
        }

        if (array_key_exists('is_active', $data)) {
            $lab->is_active = (bool) $data['is_active'];
        }

        $lab->save();

        return $lab->fresh() ?? $lab;
    }

    public function delete(User $user, Lab $lab): void
    {
        $this->assertOwns($user, $lab);

        if ($lab->is_internal) {
            throw ValidationException::withMessages([
                'lab' => ['The internal lab cannot be deleted.'],
            ]);
        }

        if ($lab->orders()->exists()) {
            throw ValidationException::withMessages([
                'lab' => ['Lab has orders and cannot be deleted.'],
            ]);
        }

        $lab->delete();
    }

    private function assertOwns(User $user, Lab $lab): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $lab->subscriber_id !== (int) $subscriber->id) {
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
