<?php

namespace App\Services\OTA\Cache\Infrastructure\Feeds\Sepehr;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\BulkFeed;
use App\Services\OTA\Cache\Application\Contracts\PoolableFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Lookup;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\FlightActiveRoute;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Availability\SepehrV18Client;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Mapper\SepehrV18ShapeMapper;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * کش سپهر (V12 SearchByRouteAndDate، مسیر به مسیر). هر slot = (حساب، مبدأ، مقصد، تاریخ) با یک درخواست.
 *
 * کشف: درخواست ندارد؛ از جدول موجود flight_active_route (که کرون قدیمی GetActiveRoutes پر می‌کند) برای colleague همین حساب
 * و روزهای هفته‌ی روشن ساخته می‌شود؛ پهنا = suppliers.sepehr.horizon_days.
 * پاسخ خام همان JSON سپهر (CharterFlights/WebserviceFlights) است و هنگام جستجو دقیقاً به mapper قدیمی SepehrApi داده می‌شود.
 */
final class SepehrFeed implements PoolableFeed, BulkFeed
{
    private const PATH = '/api/Partners/Flight/Availability/V12/SearchByRouteAndDate';

    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    private ?bool $hasCacheColumns = null;

    public function __construct(
        private readonly Lookup $lookup,
        private readonly int $timeout = 20,
        private readonly int $horizonDays = 45,
    ) {
    }

    public function service(): string
    {
        return 'sepehr';
    }

    public function discoversRoutes(): bool
    {
        return true;
    }

    public function discover(ApplicationInterface $account, string $from, string $to): array
    {
        if ($account->object === null) {
            return [];
        }

        $end = Carbon::parse($from)->addDays(max(1, $this->horizonDays) - 1);
        if ($end->gt(Carbon::parse($to))) {
            $end = Carbon::parse($to);
        }

        $routes = [];
        foreach (FlightActiveRoute::query()->where('colleague', $account->object)->get() as $row) {
            $origin = $this->lookup->airportIata((int) $row->origin);
            $destination = $this->lookup->airportIata((int) $row->destination);
            if ($origin === null || $destination === null) {
                continue;
            }

            for ($day = Carbon::parse($from); $day->lte($end); $day->addDay()) {
                if ((int) ($row->{strtolower($day->englishDayOfWeek)} ?? 0) === 1) {
                    $routes[$origin . '|' . $destination . '|' . $day->toDateString()] = [
                        'origin' => $origin, 'destination' => $destination, 'date' => $day->toDateString(),
                    ];
                }
            }
        }

        return array_values($routes);
    }

    public function refresh(ApplicationInterface $account, string $origin, string $destination, string $date, array $previous): FeedResult
    {
        try {
            $response = Http::timeout($this->timeout)->connectTimeout(5)->post($this->url($account), $this->params($account, $origin, $destination, $date));
        } catch (Throwable $e) {
            $response = $e;
        }

        return $this->resultFrom($account, $response, $previous);
    }

    public function pooledRequest(Pool $pool, string $as, ApplicationInterface $account, string $origin, string $destination, string $date, ?int $timeout = null): void
    {
        $pool->as($as)->connectTimeout(5)->timeout($timeout ?? $this->timeout)->post($this->url($account), $this->params($account, $origin, $destination, $date));
    }

    private function url(ApplicationInterface $account): string
    {
        return $this->v18()
            ? SepehrV18Client::url((string) $account->url, SepehrV18Client::SEARCH_PATH)
            : rtrim((string) $account->url, '/') . self::PATH;
    }

    /** نمایش/کش سپهر روی V18 (کد درخواست و تبدیل در Providers/Sepehr/V2)؛ لاک و رزرو همیشه V1 */
    private function v18(): bool
    {
        return (int) config('ota_cache.suppliers.sepehr.version', 12) === 18;
    }

    private function flightSource(): string
    {
        return (string) config('ota_cache.suppliers.sepehr.flight_source', 'All');
    }

    public function bulkEnabled(): bool
    {
        return $this->v18() && (bool) config('ota_cache.suppliers.sepehr.bulk', true);
    }

    public function bulkWindows(): array
    {
        return array_values((array) config('ota_cache.suppliers.sepehr.bulk_windows', [[0, 1, 8], [2, 7, 30], [8, 45, 360]]));
    }

    public function fetchRange(ApplicationInterface $account, string $from, string $to): array
    {
        $url = SepehrV18Client::url((string) $account->url, SepehrV18Client::BULK_PATH);
        $maxPages = (int) config('ota_cache.suppliers.sepehr.bulk_max_pages', 50);
        $byRoute = [];
        $page = 1;

        do {
            $body = SepehrV18Client::bulkBody((string) $account->username, (string) $account->password, $from, $to, $this->flightSource(), $page);
            try {
                $response = Http::connectTimeout(5)->timeout((int) config('ota_cache.suppliers.sepehr.bulk_timeout', 90))
                    ->withOptions(['decode_content' => 'gzip'])->post($url, $body);
            } catch (Throwable $e) {
                throw new FeedFailed('Sepehr bulk failed: ' . AccountRepository::redact($e->getMessage(), $account), $page);
            }
            $raw = $this->decode($account, $response, 'FlightList', $page);
            // هر صفحه همان لحظه به مسیر/تاریخ بخش می‌شود تا آرایه‌ی «همه‌ی پروازها» دوباره ساخته نشود
            foreach ($raw['FlightList'] as $flight) {
                $origin = is_array($flight['Origin'] ?? null) ? ($flight['Origin']['Code'] ?? '') : ($flight['Origin'] ?? '');
                $destination = is_array($flight['Destination'] ?? null) ? ($flight['Destination']['Code'] ?? '') : ($flight['Destination'] ?? '');
                $date = substr((string) ($flight['DepartureDateTime'] ?? ''), 0, 10);
                if ($origin !== '' && $destination !== '' && $date !== '') {
                    $byRoute[strtoupper($origin) . '|' . strtoupper($destination) . '|' . $date][] = $flight;
                }
            }
            $more = ! empty($raw['HasNextPage']);
            unset($raw, $response);
            if ($more && $page >= $maxPages) {
                // نتیجه‌ی ناقص نباید slotها را «بدون پرواز» کند
                throw new FeedFailed('Sepehr bulk: more than ' . $maxPages . ' pages', $page);
            }
            $page++;
        } while ($more);

        // هر مسیر پس از تبدیل، پروازهای خام خودش را آزاد می‌کند (حافظه‌ی اوج = خام + یک مسیر، نه خام + همه‌ی تبدیل‌شده‌ها)
        foreach ($byRoute as $route => $list) {
            $byRoute[$route] = SepehrV18ShapeMapper::toV12($list);
        }

        return ['routes' => $byRoute, 'requests' => $page - 1];
    }

    public function resultFor(array $raw, array $previous): FeedResult
    {
        $raw += ['CharterFlights' => [], 'WebserviceFlights' => []];

        return $this->result($raw, $previous, 0);
    }

    private function decode(ApplicationInterface $account, Response $response, string $expected, int $requests): array
    {
        $raw = $response->json();
        if (! is_array($raw)) {
            throw new FeedFailed('Sepehr invalid response, HTTP ' . $response->status(), $requests);
        }
        if (isset($raw['ErrorMessage']) || isset($raw['Message'])) {
            throw new FeedFailed('Sepehr error: ' . AccountRepository::redact((string) ($raw['ErrorMessage'] ?? $raw['Message']), $account), $requests);
        }
        if (! isset($raw[$expected]) || ! is_array($raw[$expected])) {
            throw new FeedFailed('Sepehr response without ' . $expected, $requests);
        }

        return $raw;
    }

    private function params(ApplicationInterface $account, string $origin, string $destination, string $date): array
    {
        if ($this->v18()) {
            return SepehrV18Client::searchBody((string) $account->username, (string) $account->password, $origin, $destination, $date, $this->flightSource());
        }

        return [
            'Username' => $account->username,
            'Password' => md5((string) $account->password),
            'OriginIataCode' => $origin,
            'DestinationIataCode' => $destination,
            'DepartureDate' => $date,
            'ReturningDate' => '',
            'FetchSupplierWebserviceFlights' => true,
            'FetchFlighsWithBookingPolicy' => true,
            'Language' => 'FA',
        ];
    }

    public function resultFrom(ApplicationInterface $account, mixed $response, array $previous): FeedResult
    {
        if (! $response instanceof Response) {
            $why = $response instanceof Throwable ? $response->getMessage() : 'no response';
            throw new FeedFailed('Sepehr request failed: ' . AccountRepository::redact($why, $account));
        }
        if ($this->v18()) {
            $data = $this->decode($account, $response, 'ItineraryList', 1);
            $flights = [];
            foreach ($data['ItineraryList'] as $itinerary) {
                array_push($flights, ...($itinerary['FlightList'] ?? []));
            }

            return $this->result(SepehrV18ShapeMapper::toV12($flights), $previous, 1);
        }

        $raw = $response->json();

        if (! is_array($raw)) {
            throw new FeedFailed('Sepehr invalid response, HTTP ' . $response->status());
        }
        if (isset($raw['ErrorMessage']) || isset($raw['Message'])) {
            throw new FeedFailed('Sepehr error: ' . AccountRepository::redact((string) ($raw['ErrorMessage'] ?? $raw['Message']), $account));
        }

        return $this->result($raw, $previous, 1);
    }

    /** داده‌ی خام به شکل V12 ⇒ نتیجه (پاسخ خام + پرواز/کلاس تجزیه‌شده) */
    private function result(array $raw, array $previous, int $requests): FeedResult
    {
        $flights = [];
        foreach (['CharterFlights', 'WebserviceFlights'] as $group) {
            foreach ($raw[$group] ?? [] as $item) {
                $parsed = $this->parseFlight((array) $item, $previous, $group === 'CharterFlights' ? 'Charter' : 'WebService');
                if ($parsed !== null) {
                    $flights[] = $parsed;
                }
            }
        }

        return new FeedResult(json_encode($raw, JSON_UNESCAPED_UNICODE), $flights, $requests);
    }

    /** @return array<string, mixed>|null */
    private function parseFlight(array $item, array $previous, string $type): ?array
    {
        $flightNo = (string) ($item['FlightNumber'] ?? '');
        $departure = (string) ($item['DepartureDateTime'] ?? '');
        if ($flightNo === '' || $departure === '') {
            return null;
        }
        $departureAt = Carbon::parse($departure);

        // مثل جستجو: محدودیت یک کلاس، کل پرواز را از کانال فروش پنهان می‌کند
        $restricted = collect($item['Classes'] ?? [])->contains(fn ($class) => ! empty($class['BookingPolicy']['RestrictedForTour'])
            || ! empty($class['BookingPolicy']['ReturningFlightMustNotEqualToAnyFlight']));

        // مثل جستجو: پرواز وب‌سرویسیِ سیستمی ایرلاین «تکمیل» نمایش داده می‌شود، حتی با صندلی
        $scheduled = $item['IsAirlineScheduleFlight'] ?? $item['IsParvazSystemiAirline'] ?? null;
        $bookable = $type !== 'WebService' || ($scheduled !== null && ! $scheduled);

        $classes = [];
        foreach ($item['Classes'] ?? [] as $class) {
            $code = (string) ($class['BookingCode'] ?? '');
            if ($code === '') {
                continue;
            }
            $seats = isset($class['AvailableSeat']) && is_numeric($class['AvailableSeat']) ? (int) $class['AvailableSeat'] : null;
            $price = isset($class['AdultFare']['TotalFare']) ? (int) $class['AdultFare']['TotalFare'] : null;
            $prev = $previous[$flightNo . '|' . $departureAt->format('Y-m-d H:i') . '|' . $code] ?? null;

            $classes[] = [
                'code' => $code,
                'cap_raw' => $seats === null ? null : (string) $seats,
                'seats' => $seats,
                'status' => ($bookable && $seats !== null && $seats > 0) ? NiraCap::OPEN : NiraCap::FULL,
                'availability_price' => $price,
                'adult' => isset($class['AdultFare']['Payable']) ? (int) $class['AdultFare']['Payable'] : null,
                'child' => isset($class['ChildFare']['Payable']) ? (int) $class['ChildFare']['Payable'] : null,
                'infant' => isset($class['InfantFare']['Payable']) ? (int) $class['InfantFare']['Payable'] : null,
                'total' => $price,
                'commission_pct' => ! empty($class['AdultFare']['BaseFare'])
                    ? (int) round((int) ($class['AdultFare']['Commision'] ?? 0) / (int) $class['AdultFare']['BaseFare'] * 100) : 0,
                'restricted' => $restricted,
                'fare_checked_at' => now(),
                'price_changed' => $prev !== null && $prev['price'] !== null && $price !== null && $prev['price'] !== $price,
            ];
        }

        return [
            'flight_no' => $flightNo,
            'departure_at' => $departureAt->format('Y-m-d H:i:s'),
            'airline' => isset($item['Airline']) ? (string) $item['Airline'] : null,
            'type' => $type,
            'classes' => $classes,
        ];
    }

    /** جدول flight_active_route را کرون قدیمی (GetActiveRoutes) نگه می‌دارد؛ کش فقط از آن می‌خواند */
    public function syncActiveRoutes(ApplicationInterface $account, array $routes): void
    {
    }

    public function routeState(ApplicationInterface $account, string $origin, string $destination): array
    {
        $row = $this->routeRow($account, $origin, $destination);

        return [
            'factor' => ($row && $this->hasCacheColumns()) ? (float) $row->cache_factor : 1.0,
            'searches_7d' => ($row && $this->hasCacheColumns()) ? (int) $row->searches_7d : 0,
            'empty_streak' => ($row && $this->hasCacheColumns()) ? (int) $row->empty_streak : 0,
        ];
    }

    public function recordRouteResult(ApplicationInterface $account, string $origin, string $destination, bool $found): void
    {
        if (! $this->hasCacheColumns()) {
            return;
        }

        $query = $this->routeQuery($account, $origin, $destination);
        if ($query === null) {
            return;
        }
        if ($found) {
            $query->update(['last_found_at' => now(), 'empty_streak' => 0]);
        } else {
            $query->increment('empty_streak');
        }
    }

    private function routeRow(ApplicationInterface $account, string $origin, string $destination): ?FlightActiveRoute
    {
        return $this->routeQuery($account, $origin, $destination)?->first();
    }

    private function routeQuery(ApplicationInterface $account, string $origin, string $destination)
    {
        $originId = $this->lookup->airportId($origin);
        $destinationId = $this->lookup->airportId($destination);
        if ($account->object === null || $originId === null || $destinationId === null) {
            return null;
        }

        return FlightActiveRoute::query()
            ->where('colleague', $account->object)
            ->where('origin', $originId)
            ->where('destination', $destinationId);
    }

    private function hasCacheColumns(): bool
    {
        return $this->hasCacheColumns ??= Schema::hasColumn('flight_active_route', 'cache_factor');
    }
}
