<?php

namespace App\Providers;

use App\Contracts\Messaging\MessageGateway;
use App\Services\Messaging\FakeMessageGateway;
use App\Services\Messaging\LogMessageGateway;
use Illuminate\Support\ServiceProvider;

class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeMessageGateway::class);

        $this->app->singleton(MessageGateway::class, function ($app): MessageGateway {
            $driver = (string) config('messaging.driver', 'log');

            return match ($driver) {
                'fake' => $app->make(FakeMessageGateway::class),
                default => $app->make(LogMessageGateway::class),
            };
        });
    }
}
