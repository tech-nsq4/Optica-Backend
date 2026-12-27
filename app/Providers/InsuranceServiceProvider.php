<?php

namespace App\Providers;

use App\Contracts\Insurance\InsuranceGateway;
use App\Services\Insurance\FakeInsuranceGateway;
use App\Services\Insurance\HttpInsuranceGateway;
use Illuminate\Support\ServiceProvider;

class InsuranceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeInsuranceGateway::class);
        $this->app->singleton(HttpInsuranceGateway::class);

        $this->app->singleton(InsuranceGateway::class, function ($app): InsuranceGateway {
            $driver = strtolower(trim((string) config('insurance.driver', 'fake')));

            return match ($driver) {
                'http' => $app->make(HttpInsuranceGateway::class),
                default => $app->make(FakeInsuranceGateway::class),
            };
        });
    }
}
