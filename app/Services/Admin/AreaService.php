<?php

namespace App\Services\Admin;

use App\Models\Shared\Area;
use App\Models\Shared\City;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AreaService
{
    /**
     * @param  array{city_id?: int|null, q?: string|null, active_only?: bool|null}  $filters
     * @return Collection<int, Area>
     */
    public function list(array $filters = []): Collection
    {
        $query = Area::query()->with('city')->orderBy('sort')->orderBy('id');

        if (filled($filters['city_id'] ?? null)) {
            $query->where('city_id', (int) $filters['city_id']);
        }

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

    public function show(Area $area): Area
    {
        return $area->load('city');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Area
    {
        $this->assertCityExists((int) $data['city_id']);

        $payload = $this->normalize($data);
        $area = Area::query()->create($payload);

        return $this->show($area);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Area $area, array $data): Area
    {
        if (array_key_exists('city_id', $data)) {
            $this->assertCityExists((int) $data['city_id']);
        }

        $area->fill($this->normalize($data, forUpdate: true, cityId: (int) ($data['city_id'] ?? $area->city_id)));
        $area->save();

        return $this->show($area->fresh(['city']) ?? $area);
    }

    public function delete(Area $area): void
    {
        $area->delete();
    }

    private function assertCityExists(int $cityId): void
    {
        if (! City::query()->whereKey($cityId)->exists()) {
            throw ValidationException::withMessages([
                'city_id' => ['The selected city is invalid.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, bool $forUpdate = false, ?int $cityId = null): array
    {
        $cityId ??= isset($data['city_id']) ? (int) $data['city_id'] : null;

        if (array_key_exists('slug', $data) && filled($data['slug'])) {
            $data['slug'] = Str::slug((string) $data['slug']);
        } elseif (! $forUpdate && filled($data['name'] ?? null) && blank($data['slug'] ?? null) && $cityId !== null) {
            $data['slug'] = $this->uniqueSlug((string) $data['name'], $cityId);
        }

        if (! $forUpdate) {
            $data['is_active'] = (bool) ($data['is_active'] ?? true);
            $data['sort'] = (int) ($data['sort'] ?? ((int) Area::query()->where('city_id', $cityId)->max('sort')) + 1);
        }

        return $data;
    }

    private function uniqueSlug(string $name, int $cityId): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'area';
        $slug = $base;
        $i = 1;

        while (Area::withTrashed()->where('city_id', $cityId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
