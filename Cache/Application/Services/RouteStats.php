<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\AirlineActiveRoute;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFare;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFlight;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\FlightActiveRoute;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\RouteStat;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Support\Facades\Schema;

/**
 * ota_cache_route_stats: یک ردیف برای هر (مسیر، تاریخ پرواز، روز ثبت)، روی همه‌ی حساب‌های آن مسیر.
 * جستجوها اول در Redis شمرده و هر ۵ دقیقه منتقل می‌شوند (هر جستجو یک نوشتن MySQL نخورد).
 */
final class RouteStats
{
    public function __construct(
        private readonly CacheRedis $redis,
        private readonly Lookup $lookup,
    ) {
    }

    /** بعد از هر به‌روزرسانی: پرواز، قیمت، صندلی و پر شدن مسیر/تاریخ */
    public function recordRefresh(int $origin, int $destination, string $date, int $priceChanges): void
    {
        $flightIds = CacheFlight::query()
            ->where('origin_airport_id', $origin)
            ->where('destination_airport_id', $destination)
            ->where('departure_date', $date)
            ->where('is_open', true)
            ->pluck('id');

        $fares = $flightIds->isEmpty()
            ? collect()
            : CacheFare::query()->whereIn('flight_id', $flightIds)->get(['flight_id', 'status', 'seats', 'adult_payable']);

        $open = $fares->where('status', 'open');
        $prices = $open->pluck('adult_payable')->filter(fn ($p) => $p !== null && $p > 0);
        $seats = (int) $open->sum('seats');
        $anyFull = $flightIds->contains(fn ($id) => ! $open->contains('flight_id', $id));

        $stat = RouteStat::query()->firstOrNew([
            'origin_airport_id' => $origin,
            'destination_airport_id' => $destination,
            'departure_date' => $date,
            'stat_date' => now()->toDateString(),
        ]);

        $stat->flights = $flightIds->count();
        $stat->min_price = $prices->isEmpty() ? null : (int) $prices->min();
        $stat->max_price = $prices->isEmpty() ? null : (int) $prices->max();
        $stat->avg_price = $prices->isEmpty() ? null : (int) round($prices->avg());
        $stat->price_changes = (int) $stat->price_changes + $priceChanges;
        $stat->seats_start ??= $seats;
        $stat->seats_end = $seats;
        if ($stat->first_full_at === null && $flightIds->isNotEmpty() && $anyFull) {
            $stat->first_full_at = now();
        }
        $stat->save();
    }

    /** انتقال شمارنده‌های جستجو از Redis و به‌روزرسانی searches_7d جدول‌های مسیر فعال. برمی‌گرداند: تعداد عضو منتقل‌شده */
    public function flushSearches(): int
    {
        $moved = 0;
        $routes = [];

        while ($counters = $this->redis->takeSearchCounters()) {
            foreach ($counters as $member => $count) {
                [$origin, $destination, $date, $day] = explode(':', $member);
                $stat = RouteStat::query()->firstOrCreate([
                    'origin_airport_id' => (int) $origin,
                    'destination_airport_id' => (int) $destination,
                    'departure_date' => $date,
                    'stat_date' => \Illuminate\Support\Carbon::createFromFormat('Ymd', $day)->toDateString(),
                ]);
                $stat->increment('searches', $count);
                $routes[$origin . ':' . $destination] = [(int) $origin, (int) $destination];
                $moved++;
            }
        }

        foreach ($routes as [$origin, $destination]) {
            $this->updateSearches7d($origin, $destination);
        }

        return $moved;
    }

    private function updateSearches7d(int $origin, int $destination): void
    {
        $since = now()->subDays(6)->toDateString();
        $sum = fn (int $o, int $d) => (int) RouteStat::query()
            ->where('origin_airport_id', $o)
            ->where('destination_airport_id', $d)
            ->where('stat_date', '>=', $since)
            ->sum('searches');

        $direct = $sum($origin, $destination);

        if (Schema::hasColumn('flight_active_route', 'searches_7d')) {
            FlightActiveRoute::query()
                ->where('origin', $origin)
                ->where('destination', $destination)
                ->update(['searches_7d' => $direct]);
        }

        // airline_active_route: رفت و برگشت یک ردیف‌اند و با IATA
        $o = $this->lookup->airportIata($origin);
        $d = $this->lookup->airportIata($destination);
        if ($o !== null && $d !== null && Schema::hasColumn('airline_active_route', 'searches_7d')) {
            $both = $direct + $sum($destination, $origin);
            AirlineActiveRoute::query()
                ->where(function ($q) use ($o, $d) {
                    $q->where(fn ($w) => $w->where('origin', $o)->where('destination', $d))
                        ->orWhere(fn ($w) => $w->where('origin', $d)->where('destination', $o));
                })
                ->update(['searches_7d' => $both]);
        }
    }
}
