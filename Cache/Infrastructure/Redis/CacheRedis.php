<?php

namespace App\Services\OTA\Cache\Infrastructure\Redis;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;

/**
 * همه‌ی کلیدهای Redis ماژول کش، روی connection جدا (ota_cache).
 *
 *   ota:cache:raw:{acct}:{o}:{d}:{date}            پاسخ خام جستجوی تأمین‌کننده (JSON ساده)
 *   ota:cache:fare:{acct}:{o}-{d}:{flightNo}:{date}:{cls}  پاسخ خام FareJS نیرا برای هر کلاس (مسیر در کلید: پرواز ترانزیت هر لگ نرخ جدا دارد)
 *   ota:cache:demand:{o}:{d}:{date}:{YmdH}         جستجوی هر ساعت (پنجره‌ی ۲۴ ساعت برای ضریب تقاضا)
 *   ota:cache:stat:{o}:{d}:{date}:{Ymd}            شمارنده‌ی جستجو برای انتقال به route_stats (+ مجموعه‌ی dirty)
 *   ota:cache:budget:{acct}:{Ymd}                  درخواست‌های امروز حساب
 *   ota:cache:breaker:{fails|open}:{acct}          قطع‌کن خطای پیاپی
 *   ota:cache:once:{name}                          قفل‌های یک‌باره (جلو انداختن slot، کشف در صف)
 */
final class CacheRedis
{
    private const DIRTY = 'ota:cache:stat:dirty';

    public function __construct(private readonly string $connection)
    {
    }

    private function redis(): Connection
    {
        return Redis::connection($this->connection);
    }

    public static function rawKey(int $account, int $origin, int $destination, string $date, string $variant = ''): string
    {
        return "ota:cache:raw:{$account}:{$origin}:{$destination}:{$date}" . ($variant === '' ? '' : ":{$variant}");
    }

    public static function fareKey(int $account, string $origin, string $destination, string $flightNo, string $date, string $class): string
    {
        return "ota:cache:fare:{$account}:{$origin}-{$destination}:{$flightNo}:{$date}:{$class}";
    }

    public function get(string $key): ?string
    {
        $value = $this->redis()->get($key);

        return is_string($value) ? $value : null;
    }

    public function put(string $key, string $value, int $ttlSeconds): void
    {
        $this->redis()->setex($key, max(60, $ttlSeconds), $value);
    }

    public function exists(string $key): bool
    {
        return (bool) $this->redis()->exists($key);
    }

    public function forget(string $key): void
    {
        $this->redis()->del($key);
    }

    /** تا پایان روز پرواز + یک ساعت */
    public static function ttlUntilEndOf(string $date): int
    {
        return (int) max(300, now()->diffInSeconds(\Illuminate\Support\Carbon::parse($date)->endOfDay()->addHour(), false));
    }

    // ── تقاضا و آمار جستجو ──────────────────────────────────────────

    public function recordSearch(int $origin, int $destination, string $date): void
    {
        $redis = $this->redis();
        $route = "{$origin}:{$destination}:{$date}";

        $hourKey = "ota:cache:demand:{$route}:" . now()->format('YmdH');
        $redis->incr($hourKey);
        $redis->expire($hourKey, 90000);

        $member = $route . ':' . now()->format('Ymd');
        $statKey = "ota:cache:stat:{$member}";
        $redis->incr($statKey);
        $redis->expire($statKey, 172800);
        $redis->sadd(self::DIRTY, $member);
    }

    public function searches24h(int $origin, int $destination, string $date): int
    {
        $keys = [];
        $hour = now();
        for ($i = 0; $i < 24; $i++) {
            $keys[] = "ota:cache:demand:{$origin}:{$destination}:{$date}:" . $hour->copy()->subHours($i)->format('YmdH');
        }

        return array_sum(array_map('intval', (array) $this->redis()->mget($keys)));
    }

    /**
     * عضوهای شمارنده‌ی جستجو که باید به route_stats منتقل شوند؛ مقدار هر کدام صفر می‌شود.
     *
     * @return array<string, int>  "o:d:date:Ymd" ⇒ تعداد
     */
    public function takeSearchCounters(int $limit = 1000): array
    {
        $redis = $this->redis();
        $members = (array) $redis->spop(self::DIRTY, $limit);
        $out = [];
        foreach ($members as $member) {
            $count = (int) $redis->getset("ota:cache:stat:{$member}", 0);
            if ($count > 0) {
                $out[$member] = $count;
            }
        }

        return $out;
    }

    // ── بودجه ──────────────────────────────────────────────────────

    public function budgetUsed(int $account): int
    {
        return (int) $this->redis()->get('ota:cache:budget:' . $account . ':' . now()->format('Ymd'));
    }

    public function budgetAdd(int $account, int $requests): void
    {
        if ($requests <= 0) {
            return;
        }
        $key = 'ota:cache:budget:' . $account . ':' . now()->format('Ymd');
        $this->redis()->incrby($key, $requests);
        $this->redis()->expire($key, 172800);
    }

    // ── قطع‌کن ─────────────────────────────────────────────────────

    public function breakerOpen(int $account): bool
    {
        return $this->exists("ota:cache:breaker:open:{$account}");
    }

    /** یک خطا ثبت می‌کند؛ true یعنی همین الان قطع‌کن باز شد. */
    public function breakerFail(int $account, int $threshold, int $minutes): bool
    {
        $redis = $this->redis();
        $failsKey = "ota:cache:breaker:fails:{$account}";
        $fails = (int) $redis->incr($failsKey);
        $redis->expire($failsKey, 3600);

        if ($fails >= $threshold) {
            $redis->setex("ota:cache:breaker:open:{$account}", $minutes * 60, '1');
            $redis->del($failsKey);

            return true;
        }

        return false;
    }

    public function breakerReset(int $account): void
    {
        $this->redis()->del("ota:cache:breaker:fails:{$account}");
    }

    public function held(string $name): bool
    {
        return (bool) $this->redis()->exists('ota:cache:once:' . $name);
    }

    /** آزاد کردن زودتر از موعد قفل once */
    public function release(string $name): void
    {
        $this->redis()->del('ota:cache:once:' . $name);
    }

    /** قفل یک‌باره: true فقط برای اولین فراخوان در بازه‌ی ttl */
    public function once(string $name, int $ttlSeconds): bool
    {
        return (bool) $this->redis()->set('ota:cache:once:' . $name, '1', 'EX', max(1, $ttlSeconds), 'NX');
    }
}
