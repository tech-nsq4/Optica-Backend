<?php

namespace App\Providers;

use App\Contracts\Insurance\InsuranceGateway;
use App\Services\Insurance\FakeInsuranceGateway;
use App\Services\Insurance\HttpInsuranceGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Safety net: ensure InsuranceGateway is always bound even if provider cache is stale.
        if (! $this->app->bound(InsuranceGateway::class)) {
            $this->app->singleton(FakeInsuranceGateway::class);

            $this->app->singleton(InsuranceGateway::class, function ($app): InsuranceGateway {
                $driver = (string) config('insurance.driver', 'fake');

                return match ($driver) {
                    'http' => $app->make(HttpInsuranceGateway::class),
                    default => $app->make(FakeInsuranceGateway::class),
                };
            });
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('admin-two-factor', function (Request $request) {
            return Limit::perMinute(5)->by(substr((string) $request->input('challenge_token'), 0, 32).'|'.$request->ip());
        });

        RateLimiter::for('subscriber-login', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->input('phone').'|'.$request->ip());
        });

        RateLimiter::for('subscriber-password-otp', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->input('phone').((string) $request->input('token')).'|'.$request->ip());
        });

        RateLimiter::for('subscriber-signup', function (Request $request) {
            return Limit::perMinute(10)->by((string) $request->input('phone').((string) $request->input('signup_token')).((string) $request->input('challenge_token')).'|'.$request->ip());
        });
    }
}
