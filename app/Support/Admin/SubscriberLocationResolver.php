<?php

namespace App\Support\Admin;

use App\Models\Shared\Area;
use App\Models\Shared\City;
use Illuminate\Validation\ValidationException;

class SubscriberLocationResolver
{
    /**
     * Resolve city_id/area_id and sync denormalized city name.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolve(array $data): array
    {
        $cityId = isset($data['city_id']) ? (int) $data['city_id'] : null;
        $areaId = array_key_exists('area_id', $data)
            ? ($data['area_id'] !== null ? (int) $data['area_id'] : null)
            : null;

        if ($areaId !== null) {
            /** @var Area $area */
            $area = Area::query()->with('city')->findOrFail($areaId);

            if ($cityId !== null && (int) $area->city_id !== $cityId) {
                throw ValidationException::withMessages([
                    'area_id' => ['The selected area does not belong to the selected city.'],
                ]);
            }

            $cityId = (int) $area->city_id;
            $data['city_id'] = $cityId;
            $data['area_id'] = $areaId;
            $data['city'] = $area->city?->name_ar ?? $data['city'] ?? null;

            return $data;
        }

        if ($cityId !== null) {
            /** @var City $city */
            $city = City::query()->findOrFail($cityId);
            $data['city_id'] = $cityId;
            $data['city'] = $city->name_ar;

            if (array_key_exists('area_id', $data) && $data['area_id'] === null) {
                $data['area_id'] = null;
            }
        }

        return $data;
    }
}
