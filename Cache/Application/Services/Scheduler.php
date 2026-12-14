<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Services\OTA\Cache\Domain\IntervalPolicy;
use App\Services\OTA\Cache\Domain\Tier;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Support\Carbon;

/**
 * سررسید بعدی هر slot (سرویس‌های مسیر به مسیر: نیرا و بعداً سپهر). زمان‌ها به وقت تهران (app.timezone).
 */
final class Scheduler
{
    public function __construct(
        private readonly IntervalPolicy $policy,
        private readonly CacheRedis $redis,
    ) {
    }

    public function tier(string $date): ?Tier
    {
        $days = (int) now()->startOfDay()->diffInDays(Carbon::parse($date)->startOfDay(), false);

        return Tier::for($days, (array) config('ota_cache.tiers'));
    }

    /**
     * @param  array{factor: float, searches_7d: int, empty_streak: int}  $route
     * @return Carbon|null  null = دیگر تازه نشود (گذشته، نزدیک پرواز، بیرون از پهنا یا ضریب دستی ۰)
     */
    public function nextDue(CacheSlot $slot, string $service, int $accountId, ?Carbon $lastDeparture, array $route): ?Carbon
    {
        $tier = $this->tier($slot->date());
        if ($tier === null || $route['factor'] <= 0) {
            return null;
        }

        // slot «به‌خواست جستجو»: اگر ۲۴ ساعت اخیر کسی جستجو نکرده دیگر تازه نمی‌شود؛ جستجوی بعدی دوباره فعالش می‌کند
        if (config("ota_cache.suppliers.{$service}.on_demand", false) && $this->demand($slot, $route) === 0) {
            return null;
        }

        $stop = (int) config('ota_cache.stop_before_departure_minutes', 120);
        if ($lastDeparture !== null && now()->gte($lastDeparture->copy()->subMinutes($stop))) {
            return null;
        }

        $minutes = $this->policy->minutes(
            base: $tier->minutes,
            searches: $this->demand($slot, $route),
            scarcityApplies: true,
            hasOpen: $slot->has_open,
            minSeats: $slot->min_seats,
            unchanged: $slot->unchanged_count,
            emptyStreak: $route['empty_streak'],
            night: $this->policy->isNight((int) now()->format('G')),
            routeFactor: $route['factor'],
            budgetPressure: $this->budgetPressure($service, $accountId),
        );

        // کف دستی هر تأمین‌کننده (راویس: ۵ دقیقه)
        $minutes = max($minutes, (int) config("ota_cache.suppliers.{$service}.floor_minutes", 0));

        $next = now()->addMinutes($minutes);

        // آخرین فرصت: تا «۲ ساعت مانده به آخرین پرواز» و نه بعد از آن
        if ($lastDeparture !== null) {
            $limit = $lastDeparture->copy()->subMinutes($stop);
            if ($next->gt($limit)) {
                $next = $limit;
            }
        }

        return $next;
    }

    /** جستجوی ۲۴ ساعت همین slot؛ اگر صفر بود، میانگین روزانه‌ی ۷ روز مسیر (slot تازه‌ی مسیر پرطرفدار سرد شروع نشود) */
    public function demand(CacheSlot $slot, array $route): int
    {
        $searches = $this->redis->searches24h($slot->origin_airport_id, $slot->destination_airport_id, $slot->date());

        return $searches > 0 ? $searches : (int) ceil(($route['searches_7d'] ?? 0) / 7);
    }

    /** مصرف امروز ÷ مصرف مجاز تا این لحظه (≥ ۱ یعنی جلوتر از برنامه) */
    public function budgetPressure(string $service, int $accountId): float
    {
        $budget = (int) config("ota_cache.suppliers.{$service}.daily_budget", 0);
        if ($budget <= 0) {
            return 1.0;
        }

        $elapsed = max(1 / 24, now()->secondsSinceMidnight() / 86400);
        $allowed = $budget * $elapsed;

        return max(1.0, $this->redis->budgetUsed($accountId) / max(1, $allowed));
    }

    public function budgetLeft(string $service, int $accountId): int
    {
        $budget = (int) config("ota_cache.suppliers.{$service}.daily_budget", 0);

        return $budget <= 0 ? PHP_INT_MAX : max(0, $budget - $this->redis->budgetUsed($accountId));
    }

    /** اولین سررسید slot تازه: پخش تصادفی در طول پیش‌فرض پله تا همه با هم سررسید نشوند */
    public function initialDue(string $date): ?Carbon
    {
        $tier = $this->tier($date);

        return $tier === null ? null : now()->addSeconds(random_int(0, $tier->minutes * 60));
    }
}
