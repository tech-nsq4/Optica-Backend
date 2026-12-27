<?php

namespace App\Services\Admin;

use App\Models\Shared\City;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class CityService
{
    /**
     * @param  array{q?: string|null, active_only?: bool|null}  $filters
     * @return Collection<int, City>
     */
    public function list(array $filters = []): Collection
    {
        $query = City::query()->withCount('areas')->orderBy('sort')->orderBy('id');

        if (($filters['active_only'] ?? false) === true) {
            $query->where('is_active', true);
        }

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function ($builder) use ($q): void {
                $builder
                    ->where('name', 'like', "%{$q}%")
                    ->orWhere('name_ar', 'like', "%{$q}%")
                    ->orWhere('slug', 'like', "%{$q}%");
            });
        }

        return $query->get();
    }

    public function show(City $city): City
    {
        return $city->loadCount('areas')->load(['areas' => fn ($q) => $q->orderBy('sort')->orderBy('id')]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): City
    {
        $payload = $this->normalize($data);
        $city = City::query()->create($payload);

        return $this->show($city);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(City $city, array $data): City
    {
        $city->fill($this->normalize($data, forUpdate: true));
        $city->save();

        return $this->show($city->fresh() ?? $city);
    }

    public function delete(City $city): void
    {
        $city->areas()->delete();
        $city->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, bool $forUpdate = false): array
    {
        if (array_key_exists('slug', $data) && filled($data['slug'])) {
            $data['slug'] = Str::slug((string) $data['slug']);
        } elseif (! $forUpdate && filled($data['name'] ?? null) && blank($data['slug'] ?? null)) {
            $data['slug'] = $this->uniqueSlug((string) $data['name']);
        }

        if (! $forUpdate) {
            $data['is_active'] = (bool) ($data['is_active'] ?? true);
            $data['sort'] = (int) ($data['sort'] ?? ((int) City::query()->max('sort')) + 1);
        }

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'city';
        $slug = $base;
        $i = 1;

        while (City::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
