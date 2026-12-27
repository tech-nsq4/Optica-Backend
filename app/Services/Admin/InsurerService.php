<?php

namespace App\Services\Admin;

use App\Models\Shared\Insurer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class InsurerService
{
    /**
     * @param  array{q?: string|null, active_only?: bool|null}  $filters
     * @return Collection<int, Insurer>
     */
    public function list(array $filters = []): Collection
    {
        $query = Insurer::query()
            ->orderBy('sort')
            ->orderBy('id');

        if (($filters['active_only'] ?? false) === true) {
            $query->where('is_active', true);
        }

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function ($builder) use ($q): void {
                $builder
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('name_ar', 'like', "%{$q}%")
                    ->orWhere('nphies_payer_id', 'like', "%{$q}%");
            });
        }

        return $query->get();
    }

    public function show(Insurer $insurer): Insurer
    {
        return $insurer;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Insurer
    {
        return Insurer::query()->create($this->normalize($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Insurer $insurer, array $data): Insurer
    {
        $insurer->fill($this->normalize($data, forUpdate: true));
        $insurer->save();

        return $insurer->fresh() ?? $insurer;
    }

    public function delete(Insurer $insurer): void
    {
        $insurer->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, bool $forUpdate = false): array
    {
        if (array_key_exists('nphies_payer_id', $data)) {
            $data['nphies_payer_id'] = Str::upper((string) $data['nphies_payer_id']);
        }

        if (! $forUpdate) {
            $data['is_active'] = (bool) ($data['is_active'] ?? true);
            $data['sort'] = (int) ($data['sort'] ?? ((int) Insurer::query()->max('sort')) + 1);
            $data['name_ar'] = $data['name_ar'] ?? null;
        }

        return $data;
    }
}
