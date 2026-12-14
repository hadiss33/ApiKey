<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Services\OTA\Cache\Application\Contracts\BulkFeed;
use App\Services\OTA\Cache\Infrastructure\Jobs\BulkRefreshJob;
use App\Services\OTA\Cache\Infrastructure\Jobs\DiscoverAccountJob;
use App\Services\OTA\Cache\Infrastructure\Jobs\RefreshSlotsJob;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;

/**
 * هر دقیقه: برای هر حساب فعال تأمین‌کننده‌های روشن، slotهای سررسیدشده را (به ترتیب تقاضا، به‌اندازه‌ی ظرفیت دقیقه و باقی‌مانده‌ی بودجه)
 * برمی‌دارد، اتمیک «اجاره» می‌کند (سررسید ← چند دقیقه بعد؛ اگر جاب بمیرد خودش برمی‌گردد) و یک جاب برای هر حساب می‌فرستد.
 * حساب تازه‌ای که کشف نشده، اول کشف می‌شود. حساب غیرفعال اصلاً خوانده نمی‌شود.
 */
final class Dispatcher
{
    public function __construct(
        private readonly FeedRegistry $feeds,
        private readonly AccountRepository $accounts,
        private readonly Scheduler $scheduler,
        private readonly CacheRedis $redis,
    ) {
    }

    /** @return array<int, int>  حساب ⇒ تعداد slot فرستاده‌شده */
    public function run(): array
    {
        $sent = [];
        $queue = (string) config('ota_cache.queue', 'snailJob');
        $lease = (int) config('ota_cache.lease_minutes', 5);

        foreach ($this->feeds->enabledServices() as $service) {
            $perMinute = (int) config("ota_cache.suppliers.{$service}.per_minute", 20);

            foreach ($this->accounts->active($service) as $account) {
                $accountId = (int) $account->id;

                if ($this->feeds->get($service)?->discoversRoutes() && ! Discovery::discoveredRecently($accountId)) {
                    if ($this->redis->once("discover:{$accountId}", 30 * 60)) {
                        DiscoverAccountJob::dispatch($accountId)->onQueue($queue);
                    }
                    // کشف شکست خورده/کهنه: slotهای موجود همچنان تازه می‌شوند (فقط حساب کاملاً تازه منتظر کشف می‌ماند)
                    $bulkFeed = $this->feeds->get($service); // دریافت یک‌جا خودش slot می‌سازد و منتظر کشف نمی‌ماند
                    if (! ($bulkFeed instanceof BulkFeed && $bulkFeed->bulkEnabled())
                        && ! CacheSlot::query()->where('application_interface_id', $accountId)->exists()) {
                        continue;
                    }
                }

                if ($this->redis->breakerOpen($accountId)) {
                    continue;
                }

                // دریافت یک‌جا (سپهر V18): جاب بازه‌ای به‌جای جاب برای هر slot
                $feed = $this->feeds->get($service);
                if ($feed instanceof BulkFeed && $feed->bulkEnabled()) {
                    $windows = $this->bulk($feed, $accountId, $queue);
                    if ($windows > 0) {
                        $sent[$accountId] = $windows;
                    }
                    continue;
                }

                $take = min($perMinute, $this->scheduler->budgetLeft($service, $accountId));
                if ($take <= 0) {
                    continue;
                }

                $due = CacheSlot::query()
                    ->where('application_interface_id', $accountId)
                    ->whereNotNull('next_due_at')
                    ->where('next_due_at', '<=', now())
                    ->where('departure_date', '>=', now()->toDateString())
                    ->orderBy('next_due_at')
                    ->limit($take * 3)
                    ->get();
                if ($due->isEmpty()) {
                    continue;
                }

                // اول آنچه کاربر همین الان خواسته و نداشتیم (WANTED)، بعد پرجستجوترها (فشار بودجه اول مسیرهای بی‌جستجو را کند می‌کند)
                $picked = $due
                    ->sortBy(fn (CacheSlot $s) => [
                        $s->next_due_at?->toDateTimeString() === CacheSearch::WANTED ? 0 : 1,
                        -$this->redis->searches24h($s->origin_airport_id, $s->destination_airport_id, $s->date()),
                    ])
                    ->take($take)
                    ->pluck('id')
                    ->all();

                // پس‌فشار: تا دسته‌ی قبلی این حساب تمام نشده دسته‌ی تازه به صف نمی‌رود. وگرنه وقتی ورکر عقب بیفتد، اجاره‌ی
                // slotها تمام می‌شود، دوباره فرستاده می‌شوند و صف بی‌انتها (با درخواست تکراری) رشد می‌کند. ttl برای جاب مرده است.
                if (! $this->redis->once("batch:{$accountId}", 15 * 60)) {
                    continue;
                }

                CacheSlot::query()->whereIn('id', $picked)->update(['next_due_at' => now()->addMinutes($lease)]);
                RefreshSlotsJob::dispatch($accountId, $picked)->onQueue($queue);
                $sent[$accountId] = count($picked);
            }
        }

        return $sent;
    }

    /** برای هر بازه‌ای که موعدش رسیده یک BulkRefreshJob؛ @return int تعداد جاب */
    private function bulk(BulkFeed $feed, int $accountId, string $queue): int
    {
        $sent = 0;
        if ($this->scheduler->budgetLeft($feed->service(), $accountId) <= 0) {
            return 0;
        }
        foreach ($feed->bulkWindows() as [$from, $to, $minutes]) {
            if ($this->redis->once("bulk:{$accountId}:{$from}", max(1, (int) $minutes) * 60)) {
                BulkRefreshJob::dispatch($accountId, (int) $from, (int) $to)->onQueue($queue);
                $sent++;
            }
        }

        return $sent;
    }

    /** کشف روزانه‌ی همه‌ی حساب‌های تأمین‌کننده‌های روشن (۰۳:۳۰) */
    public function discoverAll(): int
    {
        $count = 0;
        $queue = (string) config('ota_cache.queue', 'snailJob');
        foreach ($this->feeds->enabledServices() as $service) {
            if (! $this->feeds->get($service)?->discoversRoutes()) {
                continue;
            }
            foreach ($this->accounts->active($service) as $account) {
                DiscoverAccountJob::dispatch((int) $account->id)->onQueue($queue);
                $count++;
            }
        }

        return $count;
    }

    /**
     * شروع اولیه: کشف همه‌ی حساب‌های روشن (یا یک حساب) و بعد از آن پر کردن فوری کش (warm).
     *
     * @return int  تعداد جاب کشفِ فرستاده‌شده
     */
    public function start(?int $accountId = null): int
    {
        $count = 0;
        $queue = (string) config('ota_cache.queue', 'snailJob');
        foreach ($this->feeds->enabledServices() as $service) {
            if (! $this->feeds->get($service)?->discoversRoutes()) {
                continue; // راویس: بدون کشف و بدون slot اولیه
            }
            foreach ($this->accounts->active($service) as $account) {
                if ($accountId !== null && (int) $account->id !== $accountId) {
                    continue;
                }
                DiscoverAccountJob::dispatch((int) $account->id, true)->onQueue($queue);
                $count++;
            }
        }

        return $count;
    }

    /**
     * پر کردن کش یک حساب: slotهایی که هنوز هیچ‌وقت پر نشده‌اند، نزدیک‌ترین تاریخ اول، در جاب‌های کوچک.
     * سقف = کمترِ warm_max_slots و بودجه‌ی باقی‌مانده تقسیم بر هزینه‌ی تقریبی اولین پر شدن هر slot
     * (یک Availability + FareJS هر کلاس)؛ بقیه را dispatcher معمولی در ادامه پر می‌کند.
     *
     * @return int  تعداد slot فرستاده‌شده
     */
    public function warm(int $accountId): int
    {
        $account = $this->accounts->findActive($accountId);
        if ($account === null || $this->redis->breakerOpen($accountId)) {
            return 0;
        }

        $service = (string) $account->service;
        $feed = $this->feeds->get($service);
        if ($feed instanceof BulkFeed && $feed->bulkEnabled()) {
            return $this->bulk($feed, $accountId, (string) config('ota_cache.queue', 'snailJob'));
        }
        $cost = max(1, (int) config("ota_cache.suppliers.{$service}.warm_cost_per_slot", 5));
        $limit = min((int) config('ota_cache.warm_max_slots', 1000), intdiv($this->scheduler->budgetLeft($service, $accountId), $cost));
        if ($limit <= 0) {
            return 0;
        }

        $ids = CacheSlot::query()
            ->where('application_interface_id', $accountId)
            ->whereNull('fetched_at')
            ->where('departure_date', '>=', now()->toDateString())
            ->orderBy('departure_date')
            ->limit($limit)
            ->pluck('id')
            ->all();
        if ($ids === []) {
            return 0;
        }

        // اجاره‌ی بلند: جاب‌ها پشت هم در صف می‌مانند و dispatcher معمولی نباید همین slotها را دوباره بردارد
        CacheSlot::query()->whereIn('id', $ids)->update(['next_due_at' => now()->addMinutes((int) config('ota_cache.warm_lease_minutes', 90))]);

        $queue = (string) config('ota_cache.queue', 'snailJob');
        foreach (array_chunk($ids, max(1, (int) config('ota_cache.warm_chunk', 20))) as $chunk) {
            RefreshSlotsJob::dispatch($accountId, $chunk)->onQueue($queue);
        }

        return count($ids);
    }
}
