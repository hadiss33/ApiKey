<?php

namespace App\Services\OTA\Cache\Infrastructure\Console;

use App\Services\OTA\Cache\Application\Services\CacheSwitch;
use App\Services\OTA\Cache\Application\Services\Cleanup;
use App\Services\OTA\Cache\Application\Services\Discovery;
use App\Services\OTA\Cache\Application\Services\Dispatcher;
use App\Services\OTA\Cache\Application\Services\FeedRegistry;
use App\Services\OTA\Cache\Application\Services\RouteStats;
use App\Services\OTA\Cache\Application\Services\SlotRefresher;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use App\Services\OTA\Cache\Application\Services\CacheSearch;
use App\Services\OTA\Cache\Infrastructure\Feeds\Nira\NiraClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

/**
 * ابزار کش پرواز:
 *   ota-cache 1 | 0                                 روشن/خاموش کردن کل کش بدون دیپلوی (0 = روند قبل)
 *   ota-cache dispatch                              برداشتن slotهای سررسیدشده و فرستادن جاب (هر دقیقه زمان‌بندی‌شده)
 *   ota-cache discover [--account=] [--sync]        کشف حساب‌ها (روزانه ۰۳:۳۰)؛ با --sync همین‌جا اجرا می‌شود
 *   ota-cache refresh --account= [--route=THR-MHD] [--date=Y-m-d] [--limit=]   به‌روزرسانی همین‌جا (بدون صف)
 *   ota-cache status                                وضعیت حساب‌ها، slotها، بودجه، قطع‌کن
 *   ota-cache cleanup                               پاکسازی (شبانه ۰۰:۰۰)
 *   ota-cache flush-stats                           انتقال شمارنده‌های جستجو به route_stats (هر ۵ دقیقه)
 *   ota-cache start [--account=]                    شروع اولیه: کشف + پر کردن فوری کش (در صف)؛ پیشرفت را با status ببین
 *   ota-cache setup [--account=]                    همه‌ی راه‌اندازی در یک دستور: migrate ← check ← start
 *   ota-cache check                                 پیش‌نیازها: جدول‌ها، اتصال Redis، روشن/خاموش، صف
 *   ota-cache migrate                               اجرای مایگریشن‌های ماژول (همان migrate --path)
 *   ota-cache search --route=THR-MHD --date= [--branch=1] [--compare]
 *        همان مسیر جستجوی سایت (حتی اگر نیرا در config خاموش باشد، فقط برای همین اجرا)؛ با --compare
 *        برای هر حساب یک AvailabilityFare زنده هم زده و Cap/Price هر کلاس با کش مقایسه می‌شود
 */
class OtaCacheCommand extends Command
{
    protected $signature = 'ota-cache {action : 1|0|dispatch|discover|refresh|status|cleanup|flush-stats|check|migrate|search|start|setup}
        {--account= : application_interface.id}
        {--route= : ORIGIN-DESTINATION (IATA)}
        {--date= : Y-m-d}
        {--limit=20 : max slots for refresh}
        {--sync : run discovery here instead of the queue}
        {--branch=1 : branch for search}
        {--compare : search: compare cached classes with a live Nira call}';

    protected $description = 'OTA flight cache: dispatch, discover, refresh, status, cleanup, flush-stats';

    public function handle(): int
    {
        if (in_array($this->argument('action'), ['1', '0'], true)) {
            return $this->switchCache($this->argument('action') === '1');
        }
        if ($this->argument('action') === 'check') {
            return $this->check();
        }
        if ($this->argument('action') === 'migrate') {
            return $this->migrate();
        }
        if ($this->argument('action') === 'setup') {
            return $this->setup(); // خودش اول migrate می‌کند، پس نباید از بررسی نبود جدول رد شود
        }

        // قبل از اجرای دستی مایگریشن، زمان‌بندی‌ها بی‌صدا رد می‌شوند
        if (! \Illuminate\Support\Facades\Schema::hasTable('ota_cache_slots')) {
            $this->warn('ota_cache tables missing: run "setup" (console: ota_cache -> setup) or php artisan migrate --path=app/Services/OTA/Cache/Database/migrations');

            return self::SUCCESS;
        }

        return match ($this->argument('action')) {
            'dispatch' => $this->dispatchDue(),
            'discover' => $this->discover(),
            'refresh' => $this->refreshNow(),
            'status' => $this->status(),
            'cleanup' => $this->cleanup(),
            'flush-stats' => $this->flushStats(),
            'search' => $this->search(),
            'start' => $this->start(),
            'setup' => $this->setup(),
            default => $this->invalid(),
        };
    }

    private function switchCache(bool $on): int
    {
        CacheSwitch::set($on);
        $this->line(CacheSwitch::isOn()
            ? 'cache ON: search reads from cache'
            : 'cache OFF: search calls suppliers live as before (Nira is not shown); background refresh stopped');

        return self::SUCCESS;
    }

    private function dispatchDue(): int
    {
        $sent = app(Dispatcher::class)->run();
        $this->line('dispatched: ' . (array_sum($sent) ?: 0) . ' slot(s) for ' . count($sent) . ' account(s)');

        return self::SUCCESS;
    }

    private function discover(): int
    {
        $accountId = $this->option('account');
        if ($accountId === null) {
            $this->line('queued discovery for ' . app(Dispatcher::class)->discoverAll() . ' account(s)');

            return self::SUCCESS;
        }

        $account = app(AccountRepository::class)->findActive((int) $accountId);
        if ($account === null) {
            $this->error('account not found or inactive');

            return self::FAILURE;
        }

        if ($this->option('sync')) {
            $ok = app(Discovery::class)->run($account);
            $last = SyncRun::query()->where('application_interface_id', $account->id)->where('kind', SyncRun::KIND_DISCOVER)->latest('id')->first();
            $this->line(($ok ? 'ok' : 'failed') . ($last?->error ? ': ' . $last->error : ''));

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        \App\Services\OTA\Cache\Infrastructure\Jobs\DiscoverAccountJob::dispatch((int) $account->id)->onQueue((string) config('ota_cache.queue', 'snailJob'));
        $this->line('queued');

        return self::SUCCESS;
    }

    private function refreshNow(): int
    {
        $account = app(AccountRepository::class)->findActive((int) $this->option('account'));
        if ($account === null) {
            $this->error('--account is required (active application_interface.id)');

            return self::FAILURE;
        }

        $query = CacheSlot::query()->where('application_interface_id', $account->id)->where('departure_date', '>=', now()->toDateString());
        if ($route = $this->option('route')) {
            [$o, $d] = array_pad(explode('-', strtoupper($route)), 2, '');
            $lookup = app(Lookup::class);
            $query->where('origin_airport_id', $lookup->airportId($o) ?? 0)->where('destination_airport_id', $lookup->airportId($d) ?? 0);
        }
        if ($date = $this->option('date')) {
            $query->where('departure_date', $date);
        }

        $refresher = app(SlotRefresher::class);
        $ok = 0;
        $slots = $query->orderBy('departure_date')->limit(max(1, (int) $this->option('limit')))->get();
        foreach ($slots as $slot) {
            $result = $refresher->refresh($slot, account: $account);
            $ok += $result ? 1 : 0;
            $this->line(sprintf('%s %d-%d %s', $result ? 'ok  ' : 'FAIL', $slot->origin_airport_id, $slot->destination_airport_id, $slot->date()));
        }
        $this->line("refreshed {$ok}/" . $slots->count());

        return self::SUCCESS;
    }

    private function status(): int
    {
        $feeds = app(FeedRegistry::class);
        $accounts = app(AccountRepository::class);
        $redis = app(CacheRedis::class);
        $rows = [];

        foreach (['nira', 'sepehr', 'ravis', 'airplus'] as $service) {
            foreach ($accounts->active($service) as $account) {
                $slots = CacheSlot::query()->where('application_interface_id', $account->id);
                $lastRun = SyncRun::query()->where('application_interface_id', $account->id)->latest('id')->first();
                $rows[] = [
                    $account->id,
                    $service . ($feeds->enabled($service) ? '' : ' (off)'),
                    $account->branch,
                    $service === 'nira' ? (AccountRepository::iata($account) ?? '-') : '-',
                    (clone $slots)->whereNotNull('fetched_at')->count() . '/' . (clone $slots)->count(),
                    (clone $slots)->whereNotNull('next_due_at')->where('next_due_at', '<=', now())->count(),
                    $redis->budgetUsed((int) $account->id) . '/' . config("ota_cache.suppliers.{$service}.daily_budget", '-'),
                    $redis->breakerOpen((int) $account->id) ? 'OPEN' : '-',
                    Discovery::discoveredRecently((int) $account->id) ? 'yes' : 'no',
                    $lastRun ? ($lastRun->ok ? 'ok ' : 'ERR ') . $lastRun->kind . ' ' . $lastRun->created_at : '-',
                ];
            }
        }

        $this->line('cache switch: ' . (CacheSwitch::isOn() ? '1 (on)' : '0 (off, old flow)'));
        $this->table(['account', 'service', 'branch', 'airline', 'cached', 'due', 'budget', 'breaker', 'discovered', 'last run'], $rows);

        return self::SUCCESS;
    }

    private function cleanup(): int
    {
        foreach (app(Cleanup::class)->run() as $what => $count) {
            $this->line("{$what}: {$count}");
        }

        return self::SUCCESS;
    }

    private function flushStats(): int
    {
        $this->line('moved: ' . app(RouteStats::class)->flushSearches());

        return self::SUCCESS;
    }

    private function start(): int
    {
        if (! app(FeedRegistry::class)->enabledServices()) {
            $this->error('no supplier enabled (config/ota_cache.php)');

            return self::FAILURE;
        }

        $account = $this->option('account') !== null ? (int) $this->option('account') : null;
        $count = app(Dispatcher::class)->start($account);
        $this->line("queued discovery + warm-up for {$count} account(s) on queue " . config('ota_cache.queue') . '.');
        if (app(FeedRegistry::class)->enabled('ravis')) {
            $this->line('ravis: no discovery; its slots are created by user searches and kept fresh while searched.');
        }
        $this->line('each account: discover -> fill nearest dates first (max ' . config('ota_cache.warm_max_slots') . ' slots, limited by daily budget).');
        $this->line('progress: ota_cache -> status (column "cached" = filled slots / total). needs a running worker on this queue.');

        return $count > 0 ? self::SUCCESS : self::FAILURE;
    }

    /** راه‌اندازی یک‌جا: مایگریشن، بررسی پیش‌نیازها، و شروع کشف + پر کردن کش */
    private function setup(): int
    {
        $this->line('== 1/3 migrate');
        if ($this->migrate() !== self::SUCCESS) {
            return self::FAILURE;
        }
        $this->line('== 2/3 check');
        if ($this->check() !== self::SUCCESS) {
            $this->error('check failed; start skipped');

            return self::FAILURE;
        }
        $this->line('== 3/3 start');

        return $this->start();
    }

    private function check(): int
    {
        $tables = ['ota_cache_slots', 'ota_cache_flights', 'ota_cache_fares', 'ota_cache_sync_runs', 'ota_cache_route_stats'];
        $missing = array_values(array_filter($tables, fn ($t) => ! Schema::hasTable($t)));
        $this->line('tables: ' . ($missing === [] ? 'ok' : 'MISSING ' . implode(', ', $missing) . ' (run: migrate)'));

        $columns = ['last_seen_at', 'searches_7d', 'empty_streak', 'last_found_at', 'cache_factor'];
        foreach (['airline_active_route', 'flight_active_route'] as $table) {
            $lack = Schema::hasTable($table) ? array_values(array_filter($columns, fn ($c) => ! Schema::hasColumn($table, $c))) : ['(table missing)'];
            $this->line("{$table}: " . ($lack === [] ? 'ok' : 'MISSING ' . implode(', ', $lack)));
        }

        try {
            $connection = (string) config('ota_cache.redis_connection', 'ota_cache');
            $db = config("database.redis.{$connection}.database");
            Redis::connection($connection)->ping();
            $this->line("redis [{$connection}, db {$db}]: ok");
        } catch (\Throwable $e) {
            $this->line('redis: FAILED ' . class_basename($e));
        }

        foreach (['nira', 'sepehr', 'ravis'] as $service) {
            $this->line(sprintf('%s: %s, active accounts: %d', $service, app(FeedRegistry::class)->enabled($service) ? 'ENABLED' : 'disabled (config/ota_cache.php)', app(AccountRepository::class)->active($service)->count()));
        }
        $this->line('queue: ' . config('queue.default') . ' / ' . config('ota_cache.queue') . ' (needs a worker on this queue)');
        $this->line('database: ' . config('database.default') . (config('database.default') === 'mysql_demo' ? ' (demo: cache is off)' : ''));

        return $missing === [] ? self::SUCCESS : self::FAILURE;
    }

    private function migrate(): int
    {
        // $this->call نه Artisan::call: فراخوانی تو در تو با Artisan::call بافر خروجی دستور بیرونی (کنسول وب) را جایگزین می‌کند
        return $this->call('migrate', ['--path' => 'app/Services/OTA/Cache/Database/migrations', '--force' => true]);
    }

    private function search(): int
    {
        [$o, $d] = array_pad(explode('-', strtoupper((string) $this->option('route'))), 2, '');
        $date = (string) ($this->option('date') ?: now()->addDay()->toDateString());
        if ($o === '' || $d === '') {
            $this->error('--route=ORIGIN-DESTINATION is required');

            return self::FAILURE;
        }

        $lookup = app(Lookup::class);
        $branch = (int) $this->option('branch');
        $accounts = app(AccountRepository::class)->niraForBranch($branch);
        $this->line(sprintf('search %s-%s %s branch %d — nira accounts: %s', $o, $d, $date, $branch, $accounts->isEmpty() ? 'none' : $accounts->map(fn ($a) => $a->id . '(' . AccountRepository::iata($a) . ')')->implode(', ')));

        // وضعیت slot قبل از جستجو: از کش می‌آید یا زنده؟
        $slots = CacheSlot::query()->whereIn('application_interface_id', $accounts->pluck('id'))
            ->where('origin_airport_id', $lookup->airportId($o) ?? 0)->where('destination_airport_id', $lookup->airportId($d) ?? 0)
            ->where('departure_date', $date)->get()->keyBy('application_interface_id');
        foreach ($accounts as $account) {
            $slot = $slots->get($account->id);
            $this->line(sprintf('  slot %d: %s', $account->id, $slot === null ? 'none'
                : 'fetched ' . ($slot->fetched_at ? (int) $slot->fetched_at->diffInSeconds(now(), true) . 's ago (' . $slot->fetched_at->format('H:i:s') . ')' : 'never') . ', next ' . ($slot->next_due_at?->format('H:i:s') ?? '-') . ', unchanged ' . $slot->unchanged_count));
        }

        $lastRun = (int) SyncRun::query()->max('id');
        $enabled = config('ota_cache.suppliers.nira.enabled');
        config(['ota_cache.suppliers.nira.enabled' => true]);
        $started = microtime(true);
        try {
            $results = app(CacheSearch::class)->nira($o, $d, $date, $branch);
        } finally {
            config(['ota_cache.suppliers.nira.enabled' => $enabled]);
        }
        $ms = (int) ((microtime(true) - $started) * 1000);
        $live = SyncRun::query()->where('id', '>', $lastRun)->get();
        $this->line(sprintf('took %d ms; supplier calls during search: %s', $ms, $live->isEmpty() ? 'none (served from cache)'
            : $live->map(fn ($r) => $r->kind . '#' . $r->application_interface_id . ' ' . ($r->ok ? 'ok' : 'FAILED: ' . $r->error))->implode('; ')));

        $cached = [];
        foreach ($results as $result) {
            foreach ($result['Data']['Information'] ?? [] as $flight) {
                $this->line(sprintf('%s %s %s', $flight['FlightNumber'] ?? '?', $flight['DepartureDateTime'] ?? '?', $flight['DisplayableService'] ?? ''));
                foreach ($flight['Classes'] ?? [] as $class) {
                    $this->line(sprintf('    %-4s %-10s seats %-5s adult %s', $class['CabinType']['iata'] ?? $class['CabinType']['title_en'] ?? '?', $class['Status'] ?? '?',
                        var_export($class['AvailableSeat'] ?? null, true), $class['Financial']['Adult']['Payable'] ?? '-'));
                }
            }
            foreach ($result['Result']['AvailableFlights'] ?? [] as $raw) {
                foreach ($raw['ClassesStatus'] ?? [] as $c) {
                    $cached[$raw['FlightNo'] . '|' . $c['FlightClass']] = $c['Cap'] . ' / ' . $c['Price'];
                }
            }
        }
        if ($results === []) {
            $this->line('no result (no account, no flight on this route/date, or supplier failed — see slot/supplier lines)');
        }

        if ($this->option('compare')) {
            $this->compareLive($accounts, $o, $d, $date, $cached);
        }

        return self::SUCCESS;
    }

    /** یک AvailabilityFare زنده برای هر حساب و مقایسه‌ی Cap/Price هر کلاس با همان داده‌ای که جستجو از کش خواند */
    private function compareLive($accounts, string $o, string $d, string $date, array $cached): void
    {
        $same = 0;
        $diff = 0;
        $failed = false;
        foreach ($accounts as $account) {
            try {
                $live = app(NiraClient::class)->availability($account, (string) AccountRepository::iata($account), $o, $d, $date);
            } catch (\Throwable $e) {
                $this->line("compare {$account->id}: live call FAILED: " . AccountRepository::redact($e->getMessage(), $account));
                $failed = true;
                continue;
            } finally {
                app(CacheRedis::class)->budgetAdd((int) $account->id, 1);
            }
            foreach ($live['AvailableFlights'] ?? [] as $raw) {
                foreach ($raw['ClassesStatus'] ?? [] as $c) {
                    $key = $raw['FlightNo'] . '|' . $c['FlightClass'];
                    $now = $c['Cap'] . ' / ' . $c['Price'];
                    if (($cached[$key] ?? null) === $now) {
                        $same++;
                    } else {
                        $diff++;
                        $this->line(sprintf('  DIFF %s: cache %s | live %s', $key, $cached[$key] ?? '(missing)', $now));
                    }
                    unset($cached[$key]);
                }
            }
        }
        if ($failed) {
            $this->line("compare incomplete (live call failed): {$same} class(es) identical, {$diff} different among answered accounts");

            return;
        }
        foreach ($cached as $key => $value) {
            $diff++;
            $this->line(sprintf('  DIFF %s: cache %s | live (missing)', $key, $value));
        }
        $this->line("compare: {$same} class(es) identical, {$diff} different" . ($diff > 0 ? ' (normal if the cache is a few minutes old; run search again right after refresh)' : ''));
    }

    private function invalid(): int
    {
        $this->error('unknown action');

        return self::INVALID;
    }
}
