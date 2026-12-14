<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\BulkFeed;
use App\Services\OTA\Cache\Application\Contracts\VariantFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * به‌روزرسانی یک‌جای یک بازه‌ی تاریخ یک حساب: یک (چند صفحه) درخواست ⇒ همه‌ی slotهای بازه.
 * slot بدون تغییر فقط زمانش تازه می‌شود (بدون نوشتن دوباره). slot بازه که در پاسخ نیست = بدون پرواز.
 */
final class BulkRefresher
{
    public function __construct(
        private readonly FeedRegistry $feeds,
        private readonly SlotRefresher $refresher,
        private readonly CacheRedis $redis,
        private readonly Lookup $lookup,
    ) {
    }

    /** @return int|null  تعداد slot به‌روز شده؛ null = انجام نشد */
    public function run(ApplicationInterface $account, int $fromDay, int $toDay): ?int
    {
        $feed = $this->feeds->get((string) $account->service);
        $accountId = (int) $account->id;
        if (! $feed instanceof BulkFeed || ! $feed->bulkEnabled() || $this->redis->breakerOpen($accountId)) {
            return null;
        }

        if (! $feed instanceof VariantFeed) {
            return $this->range($account, $feed, '', $fromDay, $toDay);
        }

        // هر نوع کاربر قیمت خودش را دارد ⇒ دریافت و slot جدا
        $total = null;
        foreach ($feed->variants() as $variant) {
            $done = $this->range($account, $feed->withVariant($variant), $variant, $fromDay, $toDay);
            if ($done !== null) {
                $total = (int) $total + $done;
            }
        }

        return $total;
    }

    private function range(ApplicationInterface $account, BulkFeed $feed, string $variant, int $fromDay, int $toDay): ?int
    {
        $accountId = (int) $account->id;
        $from = now()->addDays($fromDay)->toDateString();
        $to = now()->addDays($toDay)->toDateString();
        $started = microtime(true);

        try {
            $data = $feed->fetchRange($account, $from, $to);
        } catch (Throwable $e) {
            $requests = $e instanceof FeedFailed ? $e->requests : 1;
            $message = $e instanceof FeedFailed ? $e->getMessage() : AccountRepository::redact($e->getMessage(), $account);
            $this->redis->budgetAdd($accountId, $requests);
            $this->redis->breakerFail($accountId, (int) config('ota_cache.breaker.failures', 5), (int) config('ota_cache.breaker.minutes', 30));
            $this->log($accountId, $requests, false, $message, $started);

            return null;
        }
        $this->redis->breakerReset($accountId);
        $this->redis->budgetAdd($accountId, $data['requests']);

        $slots = CacheSlot::query()
            ->where('application_interface_id', $accountId)
            ->when($variant !== '', fn ($q) => $q->where('variant', $variant))
            ->where('departure_date', '>=', $from)
            ->where('departure_date', '<=', $to)
            ->get()
            ->keyBy(fn (CacheSlot $s) => $s->routeKey());

        // (شناسه‌ی مبدأ:مقصد:تاریخ) ⇒ داده‌ی خام؛ مسیری که slot ندارد ساخته می‌شود
        $byKey = [];
        foreach ($data['routes'] as $route => $raw) {
            [$o, $d, $date] = explode('|', $route);
            $origin = $this->lookup->airportId($o);
            $destination = $this->lookup->airportId($d);
            if ($origin === null || $destination === null || $date < $from || $date > $to) {
                continue;
            }
            $key = $origin . ':' . $destination . ':' . $date;
            $byKey[$key] = $raw;
            if (! $slots->has($key)) {
                $slots->put($key, CacheSlot::query()->firstOrCreate([
                    'application_interface_id' => $accountId,
                    'origin_airport_id' => $origin,
                    'destination_airport_id' => $destination,
                    'departure_date' => $date,
                ] + ($variant !== '' ? ['variant' => $variant] : [])));
            }
        }

        $unchanged = [];
        $updated = 0;
        foreach ($slots as $key => $slot) {
            $result = $feed->resultFor($byKey[$key] ?? [], []);
            if ($slot->hash === md5($result->raw) && $slot->redis_key && $this->redis->exists($slot->redis_key)) {
                $unchanged[] = $slot->id;
                continue;
            }
            if ($this->refresher->refresh($slot, SyncRun::KIND_LIVE, $account, fn (array $previous) => $feed->resultFor($byKey[$key] ?? [], $previous))) {
                $updated++;
            }
        }

        foreach (array_chunk($unchanged, 500) as $chunk) {
            CacheSlot::query()->whereIn('id', $chunk)->update(['fetched_at' => now()]);
        }

        $this->log($accountId, $data['requests'], true, sprintf('bulk %s..%s: changed %d, same %d', $from, $to, $updated, count($unchanged)), $started);

        return $updated + count($unchanged);
    }

    private function log(int $accountId, int $requests, bool $ok, string $note, float $started): void
    {
        SyncRun::query()->create([
            'application_interface_id' => $accountId,
            'kind' => SyncRun::KIND_REFRESH,
            'requests' => min(65535, $requests),
            'ok' => $ok,
            'error' => mb_substr($note, 0, 500),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
