<?php

namespace Database\Seeders;

use Database\Seeders\Admin\AdminSeeder;
use Database\Seeders\Admin\PlatformHealthIncidentsSeeder;
use Database\Seeders\Admin\PlatformSettingsSeeder;
use Database\Seeders\Shared\CitySeeder;
use Database\Seeders\Shared\InsurersSeeder;
use Database\Seeders\Shared\PlanSeeder;
use Database\Seeders\Shared\VatRatesSeeder;
use Database\Seeders\Subscriber\DemoSubscriberSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            PlanSeeder::class,
            CitySeeder::class,
            PlatformSettingsSeeder::class,
            VatRatesSeeder::class,
            InsurersSeeder::class,
            PlatformHealthIncidentsSeeder::class,
            DemoSubscriberSeeder::class,
        ]);
    }
}
