<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Http\NiraTransport;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

final class NiraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NiraTransport::class, fn ($app) => new NiraTransport(
            $app->make(Factory::class),
            (int) config('nira.timeout.connect', 5),
            (int) config('nira.timeout.read', 30),
        ));
        $this->app->bind(NiraQueries::class, fn ($app) => new NiraQueries(
            $app->make(NiraTransport::class),
            (int) config('nira.timeout.slow', 120),
        ));
        $this->app->bind(NiraBookingCommands::class, fn ($app) => new NiraBookingCommands(
            $app->make(NiraTransport::class),
            (int) config('nira.timeout.booking', 90),
        ));
    }
}
