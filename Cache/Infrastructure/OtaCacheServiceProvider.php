<?php

namespace App\Services\OTA\Cache\Infrastructure;

use App\Services\OTA\Cache\Application\Services\FeedRegistry;
use App\Services\OTA\Cache\Domain\IntervalPolicy;
use App\Services\OTA\Cache\Infrastructure\Console\OtaCacheCommand;
use App\Services\OTA\Cache\Infrastructure\Feeds\AirPlus\AirPlusFeed;
use App\Services\OTA\Cache\Infrastructure\Feeds\Nira\NiraClient;
use App\Services\OTA\Cache\Infrastructure\Feeds\Nira\NiraFeed;
use App\Services\OTA\Cache\Infrastructure\Feeds\Ravis\RavisFeed;
use App\Services\OTA\Cache\Infrastructure\Feeds\Sepehr\SepehrFeed;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Support\ServiceProvider;

/**
 * ریشه‌ی ترکیب ماژول کش پرواز (OTA/Cache): config داخل ماژول، اتصال Feedها، دستور و زمان‌بندی.
 * کش فقط برای نمایش جستجوست؛ لاک/رزرو/استرداد دست نمی‌خورند.
 */
class OtaCacheServiceProvider extends ServiceProvider
{
    private const ROOT = __DIR__ . '/..';

    public function register(): void
    {
        // پیش‌فرض‌های ماژول زیر config/ota_cache.php پروژه (بدون .env)
        $this->mergeDefaults(self::ROOT . '/config.php', 'ota_cache');

        $this->app->singleton(CacheRedis::class, fn () => new CacheRedis((string) config('ota_cache.redis_connection', 'ota_cache')));
        $this->app->singleton(IntervalPolicy::class, fn () => new IntervalPolicy((array) config('ota_cache.factors')));
        $this->app->singleton(Lookup::class);
        $this->app->singleton(AccountRepository::class);

        $this->app->singleton(NiraClient::class, fn () => new NiraClient(
            (int) config('ota_cache.suppliers.nira.timeout', 20),
            (int) config('ota_cache.suppliers.nira.discovery_timeout', 120),
        ));
        $this->app->singleton(NiraFeed::class, fn ($app) => new NiraFeed(
            $app->make(NiraClient::class),
            $app->make(CacheRedis::class),
            (int) config('ota_cache.suppliers.nira.fare_refresh_hours', 24),
            (int) config('ota_cache.suppliers.nira.discovery_chunk_days', 30),
            (int) config('ota_cache.suppliers.nira.fare_concurrency', 4),
        ));

        $this->app->singleton(SepehrFeed::class, fn ($app) => new SepehrFeed(
            $app->make(Lookup::class),
            (int) config('ota_cache.suppliers.sepehr.timeout', 20),
            (int) config('ota_cache.suppliers.sepehr.horizon_days', 45),
        ));
        $this->app->singleton(RavisFeed::class, fn () => new RavisFeed((int) config('ota_cache.suppliers.ravis.timeout', 30)));

        $this->app->singleton(FeedRegistry::class, fn ($app) => new FeedRegistry([
            $app->make(NiraFeed::class),
            $app->make(SepehrFeed::class),
            $app->make(RavisFeed::class),
            $app->make(AirPlusFeed::class),
        ]));
    }

    public function boot(): void
    {
        // مایگریشن‌ها عمداً خودکار نیستند: php artisan migrate --path=app/Services/OTA/Cache/Database/migrations

        // بیرون از CLI هم ثبت می‌شود: منوی کنسول وب (TerminalController، عنوان ota_cache) با Artisan::call صدایش می‌زند
        $this->commands([OtaCacheCommand::class]);
        if ($this->app->runningInConsole()) {
            $this->publishes([self::ROOT . '/config.php' => config_path('ota_cache.php')], 'ota-cache-config');
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // دستورها خودشان وقتی هیچ تأمین‌کننده‌ای روشن نیست کاری نمی‌کنند
            $schedule->command('ota-cache dispatch')
                ->everyMinute()
                ->timezone('Asia/Tehran')
                ->withoutOverlapping(5)
                ->onOneServer();

            $schedule->command('ota-cache discover')
                ->dailyAt('03:30')
                ->timezone('Asia/Tehran')
                ->onOneServer();

            $schedule->command('ota-cache flush-stats')
                ->everyFiveMinutes()
                ->timezone('Asia/Tehran')
                ->withoutOverlapping(10)
                ->onOneServer();

            $schedule->command('ota-cache cleanup')
                ->dailyAt('00:00')
                ->timezone('Asia/Tehran')
                ->withoutOverlapping(60)
                ->onOneServer();
        });
    }

    /** مثل SystemLog: آرایه‌های انجمنی عمیق ادغام، آرایه‌های لیستی (tiers، factors.demand) کامل جایگزین */
    private function mergeDefaults(string $path, string $key): void
    {
        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make('config');
        $config->set($key, self::merge((array) require $path, (array) $config->get($key, [])));
    }

    /** @param  array<string, mixed>  $base */
    private static function merge(array $base, array $override): array
    {
        foreach ($override as $name => $value) {
            $base[$name] = is_array($value) && is_array($base[$name] ?? null) && ! array_is_list($value)
                ? self::merge($base[$name], $value)
                : $value;
        }

        return $base;
    }
}
