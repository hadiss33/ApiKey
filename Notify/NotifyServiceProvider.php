<?php

namespace App\Services\Notify;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class NotifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving('translator', fn ($translator) => $translator->getLoader()->addPath(__DIR__ . '/lang'));

        // مایگریشن عمداً خودکار نیست: php artisan migrate --path=app/Services/Notify/Database/migrations

        if ($this->app->runningInConsole()) {
            $this->commands([DispatchNotifyCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('notify:dispatch')
                ->everyMinute()
                ->timezone(NotifyTime::ZONE)
                ->withoutOverlapping()
                ->onOneServer();
        });

        Route::middleware('console_api')->prefix('api/v2/notify')->group(__DIR__ . '/routes.php');
    }
}
