<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Services\OTA\Cache\Application\Contracts\PoolableFeed;
use App\Services\OTA\Cache\Infrastructure\Feeds\AirPlus\AirPlusFeed;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

/**
 * دریافت زنده‌ی روزهای بی‌داده برای تقویم کمترین قیمت (خواست کاربر: تقویم منتظر ورکر نماند). درخواست‌ها هم‌زمان و
 * دسته‌دسته، نزدیک‌ترین تاریخ اول، تا سقف زمان؛ هر پاسخ همان لحظه در کش ذخیره می‌شود. هرگز exception نمی‌دهد.
 * آنچه در سقف زمان جا نشود سررسید (WANTED) می‌ماند و ورکر یا درخواست بعدی می‌گیرد.
 */
final class LiveFill
{
    public function __construct(
        private readonly FeedRegistry $feeds,
        private readonly AccountRepository $accounts,
        private readonly CacheRedis $redis,
        private readonly SlotRefresher $refresher,
        private readonly Scheduler $scheduler,
    ) {
    }

    /**
     * @param  iterable<CacheSlot>  $slots  slotهای بی‌داده‌ی تازه‌ی یک مسیر
     * @return bool  false = بخشی ماند (سقف زمان یا درخواست دیگری در حال گرفتن است)
     */
    public function slots(iterable $slots, string $origin, string $destination, float $deadline): bool
    {
        $complete = true;
        $jobs = [];
        $accounts = [];

        foreach (collect($slots)->sortBy(fn (CacheSlot $s) => $s->date()) as $slot) {
            $accountId = (int) $slot->application_interface_id;
            $account = $accounts[$accountId] ??= $this->accounts->findActive($accountId) ?? false;
            $feed = $account ? $this->feeds->get((string) $account->service) : null;
            // حساب قطع، شکست تازه یا بودجه‌ی تمام‌شده: منتظرش نمی‌مانیم
            if (! $feed instanceof PoolableFeed || ! $this->feeds->enabled((string) $account->service)
                || $this->redis->breakerOpen($accountId) || $this->redis->held("failed:{$slot->id}")
                || $this->scheduler->budgetLeft($feed->service(), $accountId) <= 0) {
                continue;
            }
            if (! $this->redis->once("calendar:{$slot->id}", 30)) {
                $complete = false;
                continue;
            }
            $jobs[] = ['slot' => $slot, 'account' => $account, 'feed' => $feed];
        }

        $timeout = max(2, (int) config('ota_cache.calendar_live.timeout', 8));
        foreach (array_chunk($jobs, max(1, (int) config('ota_cache.calendar_live.concurrency', 20))) as $chunk) {
            if (microtime(true) >= $deadline) {
                foreach ($chunk as $job) {
                    $this->redis->release("calendar:{$job['slot']->id}");
                }
                $complete = false;
                continue;
            }

            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $origin, $destination, $timeout) {
                    foreach ($chunk as $job) {
                        $job['feed']->pooledRequest($pool, 's' . $job['slot']->id, $job['account'], $origin, $destination, $job['slot']->date(), $timeout);
                    }
                });
                // نیرا هنگام پردازش برای هر کلاس نرخ جدا می‌گیرد؛ آخر دسته و فقط تا وقتی زمان مانده
                usort($chunk, fn (array $a, array $b) => ($a['feed']->service() === 'nira') <=> ($b['feed']->service() === 'nira'));
                foreach ($chunk as $job) {
                    if ($job['feed']->service() === 'nira' && microtime(true) >= $deadline) {
                        $this->redis->release("calendar:{$job['slot']->id}");
                        $complete = false;
                        continue;
                    }
                    $response = $responses['s' . $job['slot']->id] ?? null;
                    rescue(fn () => $this->refresher->refresh(
                        $job['slot'],
                        SyncRun::KIND_LIVE,
                        $job['account'],
                        fn (array $previous) => $job['feed']->resultFrom($job['account'], $response, $previous)
                    ));
                }
            } catch (\Throwable $e) {
                report($e);
                $complete = false;
            }
        }

        return $complete;
    }

    /** چارتر خودمان: یک جستجوی بازه‌ای از واسط برای همه‌ی روزهای بی‌داده‌ی مسیر */
    public function airplus(int $accountId, string $variant, string $origin, string $destination, int $originId, int $destinationId, array $dates): void
    {
        rescue(function () use ($accountId, $variant, $origin, $destination, $originId, $destinationId, $dates) {
            $feed = $this->feeds->get('airplus');
            $account = $this->accounts->findActive($accountId);
            if (! $feed instanceof AirPlusFeed || $account === null || $dates === [] || ! $this->feeds->enabled('airplus') || ! AirPlusFeed::ready()
                || ! $this->redis->once("calendar:airplus:{$accountId}:{$originId}:{$destinationId}:{$variant}", 60)) {
                return;
            }

            $feed = $feed->withVariant($variant);
            sort($dates);
            $items = $feed->fetchRoute($account, $origin, $destination, $dates[0], $dates[count($dates) - 1]);
            foreach ($dates as $date) {
                $slot = CacheSlot::query()->firstOrCreate([
                    'application_interface_id' => $accountId,
                    'origin_airport_id' => $originId,
                    'destination_airport_id' => $destinationId,
                    'departure_date' => $date,
                    'variant' => $variant,
                ]);
                $this->refresher->refresh($slot, SyncRun::KIND_LIVE, $account, fn (array $previous) => $feed->resultFromItems($items[$date] ?? [], $previous));
            }
        });
    }
}
