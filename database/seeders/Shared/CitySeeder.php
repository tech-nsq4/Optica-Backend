<?php

namespace Database\Seeders\Shared;

use App\Models\Shared\Area;
use App\Models\Shared\City;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CitySeeder extends Seeder
{
    public function run(): void
    {
        $cities = [
            [
                'name' => 'Riyadh',
                'name_ar' => 'الرياض',
                'slug' => 'riyadh',
                'sort' => 1,
                'areas' => [
                    ['name' => 'Olaya', 'name_ar' => 'العليا', 'slug' => 'olaya'],
                    ['name' => 'Malaz', 'name_ar' => 'الملز', 'slug' => 'malaz'],
                    ['name' => 'Nakheel', 'name_ar' => 'النخيل', 'slug' => 'nakheel'],
                ],
            ],
            [
                'name' => 'Jeddah',
                'name_ar' => 'جدة',
                'slug' => 'jeddah',
                'sort' => 2,
                'areas' => [
                    ['name' => 'Al Balad', 'name_ar' => 'البلد', 'slug' => 'al-balad'],
                    ['name' => 'Corniche', 'name_ar' => 'الكورنيش', 'slug' => 'corniche'],
                    ['name' => 'Obhur', 'name_ar' => 'أبحر', 'slug' => 'obhur'],
                ],
            ],
            [
                'name' => 'Dammam',
                'name_ar' => 'الدمام',
                'slug' => 'dammam',
                'sort' => 3,
                'areas' => [
                    ['name' => 'Faisaliyah', 'name_ar' => 'الفيصلية', 'slug' => 'faisaliyah'],
                    ['name' => 'Shati', 'name_ar' => 'الشاطئ', 'slug' => 'shati'],
                ],
            ],
            [
                'name' => 'Madinah',
                'name_ar' => 'المدينة',
                'slug' => 'madinah',
                'sort' => 4,
                'areas' => [
                    ['name' => 'Qibla', 'name_ar' => 'قباء', 'slug' => 'qibla'],
                ],
            ],
            [
                'name' => 'Makkah',
                'name_ar' => 'مكة',
                'slug' => 'makkah',
                'sort' => 5,
                'areas' => [
                    ['name' => 'Aziziyah', 'name_ar' => 'العزيزية', 'slug' => 'aziziyah'],
                ],
            ],
        ];

        foreach ($cities as $cityData) {
            $areas = $cityData['areas'];
            unset($cityData['areas']);

            $city = City::query()->updateOrCreate(
                ['slug' => $cityData['slug']],
                [
                    ...$cityData,
                    'is_active' => true,
                ],
            );

            foreach ($areas as $index => $areaData) {
                Area::query()->updateOrCreate(
                    [
                        'city_id' => $city->id,
                        'slug' => $areaData['slug'] ?? Str::slug($areaData['name']),
                    ],
                    [
                        'name' => $areaData['name'],
                        'name_ar' => $areaData['name_ar'],
                        'is_active' => true,
                        'sort' => $index + 1,
                    ],
                );
            }
        }
    }
}
