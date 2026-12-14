<?php

namespace App\Services\OTA\Cache\Infrastructure\Feeds\Nira;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\PoolableFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\AirlineActiveRoute;
use App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * کش نیرا. هر slot = (حساب، مبدأ، مقصد، تاریخ) از کشف NRSCWS.
 *
 * به‌روزرسانی: یک AvailabilityFareJS؛ FareJS فقط برای کلاس تازه، کلاسی که Price آن عوض شده، کلاسی که FareJS آن در Redis نیست
 * یا از fare_refresh_hours قدیمی‌تر است. پاسخ خام FareJS هر کلاس جدا در Redis می‌ماند تا mapper (NiraResultMapper) هنگام جستجو
 * آن را به‌جای درخواست زنده بخواند. شرط «کلاس قابل نمایش» همان mapper است: Price عددی و نه «-».
 */
final class NiraFeed implements PoolableFeed
{
    private ?bool $hasCacheColumns = null;

    public function __construct(
        private readonly NiraClient $client,
        private readonly CacheRedis $redis,
        private readonly int $fareRefreshHours,
        private readonly int $chunkDays = 30,
        private readonly int $fareConcurrency = 4,
    ) {
    }

    public function service(): string
    {
        return 'nira';
    }

    public function discoversRoutes(): bool
    {
        return true;
    }

    public function discover(ApplicationInterface $account, string $from, string $to): array
    {
        $routes = [];
        // بازه‌ی ۱۲۰ روزه در یک درخواست برای ایرلاین‌های بزرگ timeout می‌خورد؛ تکه‌تکه می‌گیریم.
        // اگر یک تکه شکست بخورد کل کشف شکست می‌خورد (نتیجه‌ی ناقص نباید slotها را حذف کند).
        $flights = [];
        $cursor = Carbon::parse($from);
        $end = Carbon::parse($to);
        while ($cursor->lte($end)) {
            $chunkEnd = $cursor->copy()->addDays($this->chunkDays - 1);
            if ($chunkEnd->gt($end)) {
                $chunkEnd = $end->copy();
            }
            array_push($flights, ...$this->client->flights($account, $cursor->toDateString(), $chunkEnd->toDateString()));
            $cursor = $chunkEnd->copy()->addDay();
        }

        foreach ($flights as $flight) {
            $origin = strtoupper(trim((string) ($flight['Origin'] ?? '')));
            $destination = strtoupper(trim((string) ($flight['Destination'] ?? '')));
            $date = substr(trim((string) ($flight['DepartureDateTime'] ?? '')), 0, 10);
            if ($origin === '' || $destination === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            $routes[$origin . '|' . $destination . '|' . $date] = ['origin' => $origin, 'destination' => $destination, 'date' => $date];
        }

        return array_values($routes);
    }

    public function refresh(ApplicationInterface $account, string $origin, string $destination, string $date, array $previous): FeedResult
    {
        $airline = AccountRepository::iata($account);
        if ($airline === null) {
            throw new FeedFailed('Nira account without data.iata', 0);
        }

        return $this->build($account, $airline, $this->client->availability($account, $airline, $origin, $destination, $date), $previous);
    }

    public function pooledRequest(Pool $pool, string $as, ApplicationInterface $account, string $origin, string $destination, string $date, ?int $timeout = null): void
    {
        $this->client->pooledAvailability($pool, $as, $account, (string) AccountRepository::iata($account), $origin, $destination, $date, $timeout);
    }

    public function resultFrom(ApplicationInterface $account, mixed $response, array $previous): FeedResult
    {
        return $this->build($account, (string) AccountRepository::iata($account), $this->client->availabilityFrom($account, $response), $previous);
    }

    /** پاسخ availability ⇒ FareJS کلاس‌های لازم ⇒ نتیجه */
    private function build(ApplicationInterface $account, string $airline, array $raw, array $previous): FeedResult
    {
        $requests = 1;
        $flights = [];

        // گذر ۱: کلاس‌های قابل نمایش و اینکه کدام‌ها FareJS تازه می‌خواهند
        $plan = [];
        $tasks = [];
        foreach ($raw['AvailableFlights'] as $fi => $flight) {
            $flightNo = (string) ($flight['FlightNo'] ?? '');
            $departure = (string) ($flight['DepartureDateTime'] ?? '');
            if ($flightNo === '' || $departure === '') {
                continue;
            }
            $departureAt = Carbon::parse($departure);
            $fareDate = explode(' ', $departure)[0]; // همان برش mapper
            $plan[$fi] = ['flight_no' => $flightNo, 'departure_at' => $departureAt, 'fare_date' => $fareDate, 'classes' => []];

            foreach ($flight['ClassesStatus'] ?? [] as $ci => $class) {
                if (! (is_numeric($class['Price'] ?? null) && $class['Price'] !== '-')) {
                    continue;
                }

                $code = (string) $class['FlightClass'];
                $price = (int) $class['Price'];
                $prev = $previous[$flightNo . '|' . $departureAt->format('Y-m-d H:i') . '|' . $code] ?? null;
                $fareKey = CacheRedis::fareKey((int) $account->id, (string) $flight['Origin'], (string) $flight['Destination'], $flightNo, $fareDate, $code);

                $priceChanged = $prev !== null && $prev['price'] !== null && $prev['price'] !== $price;
                $stale = $prev === null || $prev['checked_at'] === null
                    || $prev['checked_at']->lt(now()->subHours($this->fareRefreshHours));

                $plan[$fi]['classes'][$ci] = ['code' => $code, 'price' => $price, 'key' => $fareKey, 'price_changed' => $priceChanged, 'prev_checked' => $prev['checked_at'] ?? null];

                if ($prev === null || $priceChanged || $stale || ! $this->redis->exists($fareKey)) {
                    $tasks[$fi . ':' . $ci] = [
                        'origin' => (string) $flight['Origin'],
                        'destination' => (string) $flight['Destination'],
                        'class' => $code,
                        'flight_no' => $flightNo,
                        'date' => $fareDate,
                    ];
                }
            }
        }

        // گذر ۲: FareJS کلاس‌های نیازمند، هم‌زمان در دسته‌های کوچک (پاسخ خطا/بدون قیمت کش نمی‌شود)
        $fetched = $tasks === [] ? [] : $this->client->fares($account, $tasks, $this->fareConcurrency);
        $requests += count($tasks);

        // گذر ۳: ساخت خروجی
        foreach ($raw['AvailableFlights'] as $fi => $flight) {
            if (! isset($plan[$fi])) {
                continue;
            }
            $p = $plan[$fi];

            $classes = [];
            foreach ($p['classes'] as $ci => $c) {
                $taskKey = $fi . ':' . $ci;
                $fare = $fetched[$taskKey] ?? null;
                $checkedAt = $c['prev_checked'];
                if ($fare !== null) {
                    $this->redis->put($c['key'], json_encode($fare, JSON_UNESCAPED_UNICODE), CacheRedis::ttlUntilEndOf($p['fare_date']));
                    $checkedAt = now();
                } else {
                    // یک کلاس ناموفق کل slot را خراب نمی‌کند؛ اگر FareJS در Redis نباشد، هنگام نمایش زنده گرفته می‌شود
                    $fare = json_decode((string) $this->redis->get($c['key']), true) ?: [];
                }

                $cap = NiraCap::parse((string) ($flight['ClassesStatus'][$ci]['Cap'] ?? ''));
                $classes[] = [
                    'code' => $c['code'],
                    'cap_raw' => isset($flight['ClassesStatus'][$ci]['Cap']) ? mb_substr((string) $flight['ClassesStatus'][$ci]['Cap'], 0, 8) : null,
                    'seats' => $cap['seats'],
                    'status' => $cap['status'],
                    'availability_price' => $c['price'],
                    'adult' => isset($fare['AdultTotalPrice']) ? (int) $fare['AdultTotalPrice'] : null,
                    'total' => isset($fare['AdultTotalPrice']) ? (int) $fare['AdultTotalPrice'] : null,
                    'child' => isset($fare['ChildTotalPrice']) ? (int) $fare['ChildTotalPrice'] : null,
                    'infant' => isset($fare['InfantTotalPrice']) ? (int) $fare['InfantTotalPrice'] : null,
                    'fare_checked_at' => $checkedAt,
                    'price_changed' => $c['price_changed'],
                ];
            }

            $flights[] = [
                'flight_no' => $p['flight_no'],
                'departure_at' => $p['departure_at']->format('Y-m-d H:i:s'),
                'airline' => isset($flight['Airline']) ? (string) $flight['Airline'] : $airline,
                'type' => 'System',
                'classes' => $classes,
            ];
        }

        return new FeedResult(json_encode($raw, JSON_UNESCAPED_UNICODE), $flights, $requests);
    }

    /**
     * airline_active_route با همان معنای کرون قدیمی updateAirlineActiveRoute: یک ردیف برای هر (ایرلاین، جفت مسیر در هر دو جهت)
     * و ۷ ستون روز هفته = پرواز در ۷ روز آینده (فردا تا ۶ روز بعد) دارد یا نه. شکل جدول و خواندن پنل عوض نمی‌شود.
     */
    public function syncActiveRoutes(ApplicationInterface $account, array $routes): void
    {
        $airline = AccountRepository::iata($account);
        if ($airline === null) {
            return;
        }

        $windowFrom = now()->addDay()->toDateString();
        $windowTo = now()->addDays(7)->toDateString();
        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

        $pairs = [];
        foreach ($routes as $route) {
            $pair = [$route['origin'], $route['destination']];
            sort($pair);
            $key = implode('|', $pair);
            $pairs[$key] ??= ['origin' => $route['origin'], 'destination' => $route['destination'], 'days' => array_fill_keys($days, 0)];
            if ($route['date'] >= $windowFrom && $route['date'] <= $windowTo) {
                $pairs[$key]['days'][strtolower(Carbon::parse($route['date'])->format('l'))] = 1;
            }
        }

        foreach ($pairs as $pair) {
            $values = $pair['days'];
            if ($this->hasCacheColumns()) {
                $values['last_seen_at'] = now();
            }

            $existing = AirlineActiveRoute::query()->pair($airline, $pair['origin'], $pair['destination'])->first();
            if ($existing) {
                $existing->forceFill($values)->save();
            } else {
                AirlineActiveRoute::query()->create(['airline' => $airline, 'origin' => $pair['origin'], 'destination' => $pair['destination']] + $values);
            }
        }
    }

    public function routeState(ApplicationInterface $account, string $origin, string $destination): array
    {
        $airline = AccountRepository::iata($account);
        $row = ($airline !== null && $this->hasCacheColumns())
            ? AirlineActiveRoute::query()->pair($airline, $origin, $destination)->first(['cache_factor', 'searches_7d', 'empty_streak'])
            : null;

        return [
            'factor' => $row ? (float) $row->cache_factor : 1.0,
            'searches_7d' => $row ? (int) $row->searches_7d : 0,
            'empty_streak' => 0, // slotهای نیرا فقط برای تاریخ‌های دارای پرواز ساخته می‌شوند؛ پاسخ خالی در زمان‌بندی اثر نمی‌دهد
        ];
    }

    public function recordRouteResult(ApplicationInterface $account, string $origin, string $destination, bool $found): void
    {
        $airline = AccountRepository::iata($account);
        if ($airline === null || ! $this->hasCacheColumns()) {
            return;
        }

        $query = AirlineActiveRoute::query()->pair($airline, $origin, $destination);
        if ($found) {
            $query->update(['last_found_at' => now(), 'empty_streak' => 0]);
        } else {
            $query->increment('empty_streak');
        }
    }

    /** ستون‌های مایگریشن 000002 هست؟ (اگر هنوز اجرا نشده، کش بدون آن‌ها کار می‌کند) */
    private function hasCacheColumns(): bool
    {
        return $this->hasCacheColumns ??= Schema::hasColumn('airline_active_route', 'cache_factor');
    }
}
