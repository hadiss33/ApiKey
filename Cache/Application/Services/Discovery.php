<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFlight;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * کشف روزانه‌ی یک حساب: (مسیر، تاریخ)هایی که پرواز دارند ⇒ slot تازه ساخته می‌شود، slot بدون پرواز حذف می‌شود،
 * و جدول مسیر فعال همان تأمین‌کننده به‌روز می‌شود. هرگز exception بیرون نمی‌دهد.
 */
final class Discovery
{
    public function __construct(
        private readonly FeedRegistry $feeds,
        private readonly Scheduler $scheduler,
        private readonly CacheRedis $redis,
        private readonly Lookup $lookup,
    ) {
    }

    public function run(ApplicationInterface $account): bool
    {
        $feed = $this->feeds->get((string) $account->service);
        if ($feed === null) {
            return false;
        }
        if (! $feed->discoversRoutes()) {
            return true; // راویس: slot با جستجوی کاربر ساخته می‌شود؛ چیزی برای کشف نیست
        }

        $accountId = (int) $account->id;
        $started = microtime(true);
        $from = now()->toDateString();
        $to = now()->addDays((int) config('ota_cache.horizon_days', 120))->toDateString();

        try {
            $routes = $feed->discover($account, $from, $to);
        } catch (Throwable $e) {
            $message = $e instanceof FeedFailed ? $e->getMessage() : AccountRepository::redact($e->getMessage(), $account);
            $this->redis->budgetAdd($accountId, 1);
            $this->log($accountId, 1, false, $message, $started);

            return false;
        }
        $this->redis->budgetAdd($accountId, 1);

        // (مبدأ، مقصد، تاریخ) ⇒ شناسه‌ی فرودگاه؛ IATA ناشناخته رد می‌شود
        $wanted = [];
        $unknown = [];
        foreach ($routes as $route) {
            $origin = $this->lookup->airportId($route['origin']);
            $destination = $this->lookup->airportId($route['destination']);
            if ($origin === null || $destination === null) {
                $unknown[$route['origin'] . '-' . $route['destination']] = true;
                continue;
            }
            $wanted[$origin . ':' . $destination . ':' . $route['date']] = [$origin, $destination, $route['date']];
        }

        $existing = CacheSlot::query()
            ->where('application_interface_id', $accountId)
            ->where('departure_date', '>=', $from)
            ->get()
            ->keyBy(fn (CacheSlot $slot) => $slot->routeKey());

        // ساخت slotهای تازه
        $now = now();
        $insert = [];
        foreach ($wanted as $key => [$origin, $destination, $date]) {
            if ($existing->has($key)) {
                continue;
            }
            $due = $this->scheduler->initialDue($date);
            if ($due === null) {
                continue;
            }
            $insert[] = [
                'application_interface_id' => $accountId,
                'origin_airport_id' => $origin,
                'destination_airport_id' => $destination,
                'departure_date' => $date,
                'next_due_at' => $due,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($insert, 500) as $chunk) {
            CacheSlot::query()->insertOrIgnore($chunk);
        }

        // حذف slotهایی که دیگر پرواز ندارند؛ اگر کشف هیچ پروازی برنگرداند ولی قبلاً داشتیم، احتمالاً پاسخ ناقص است و چیزی حذف نمی‌شود
        $removed = 0;
        if ($wanted !== [] || $existing->isEmpty()) {
            foreach ($existing as $key => $slot) {
                if (isset($wanted[$key])) {
                    continue;
                }
                $this->removeSlot($slot);
                $removed++;
            }
        } else {
            Log::warning('OTA cache discovery returned no flights; existing slots kept', ['account' => $accountId, 'slots' => $existing->count()]);
        }

        $feed->syncActiveRoutes($account, $routes);

        $note = sprintf('slots: +%d -%d =%d', count($insert), $removed, count($wanted));
        if ($unknown !== []) {
            $note .= '; unknown airports: ' . implode(',', array_slice(array_keys($unknown), 0, 20));
        }
        $this->log($accountId, 1, true, $note, $started);

        return true;
    }

    /** آیا کشف این حساب اخیراً موفق بوده؟ (اگر بله و slotی برای مسیر/روز نیست ⇒ پرواز ندارد) */
    public static function discoveredRecently(int $accountId): bool
    {
        return SyncRun::query()
            ->where('application_interface_id', $accountId)
            ->where('kind', SyncRun::KIND_DISCOVER)
            ->where('ok', true)
            ->where('created_at', '>=', now()->subHours((int) config('ota_cache.discovery_fresh_hours', 36)))
            ->exists();
    }

    private function removeSlot(CacheSlot $slot): void
    {
        if ($slot->redis_key) {
            $this->redis->forget($slot->redis_key);
        }

        CacheFlight::query()
            ->where('application_interface_id', $slot->application_interface_id)
            ->where('origin_airport_id', $slot->origin_airport_id)
            ->where('destination_airport_id', $slot->destination_airport_id)
            ->where('departure_date', $slot->date())
            ->where('is_open', true)
            ->update(['is_open' => false, 'closed_at' => now()]);

        $slot->delete();
    }

    private function log(int $accountId, int $requests, bool $ok, ?string $note, float $started): void
    {
        SyncRun::query()->create([
            'application_interface_id' => $accountId,
            'kind' => SyncRun::KIND_DISCOVER,
            'requests' => $requests,
            'ok' => $ok,
            'error' => $note === null ? null : mb_substr($note, 0, 500),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
