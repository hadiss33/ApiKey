<?php

namespace App\Services\OTA\Cache\Infrastructure\Feeds\Ravis;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\PoolableFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Morilog\Jalali\Jalalian;
use Throwable;

/**
 * کش راویس (ravisFlightList). راویس فهرست مسیرهای فعال ندارد، پس slot فقط به‌خواست جستجوی کاربر ساخته می‌شود
 * (discoversRoutes = false) و تا وقتی کسی آن مسیر/روز را جستجو می‌کند هر «floor_minutes» تازه می‌ماند.
 * پاسخ خام همان آرایه‌ی JSON راویس است و هنگام جستجو دقیقاً به mapper قدیمی RavisApi داده می‌شود.
 */
final class RavisFeed implements PoolableFeed
{
    private const URL = 'http://flight.ravisservice.ir/api/flights/ravisFlightList';

    public function __construct(private readonly int $timeout = 30)
    {
    }

    public function service(): string
    {
        return 'ravis';
    }

    public function discoversRoutes(): bool
    {
        return false;
    }

    public function discover(ApplicationInterface $account, string $from, string $to): array
    {
        return [];
    }

    public function refresh(ApplicationInterface $account, string $origin, string $destination, string $date, array $previous): FeedResult
    {
        try {
            $response = Http::timeout($this->timeout)->connectTimeout(5)->post(self::URL, $this->params($account, $origin, $destination, $date));
        } catch (Throwable $e) {
            $response = $e;
        }

        return $this->resultFrom($account, $response, $previous);
    }

    public function pooledRequest(Pool $pool, string $as, ApplicationInterface $account, string $origin, string $destination, string $date, ?int $timeout = null): void
    {
        $pool->as($as)->connectTimeout(5)->timeout($timeout ?? $this->timeout)->post(self::URL, $this->params($account, $origin, $destination, $date));
    }

    private function params(ApplicationInterface $account, string $origin, string $destination, string $date): array
    {
        $jalali = self::jalaliDate($date);

        return [
            'CustomerId' => $account->username,
            'Airport1' => $origin,
            'Airport2' => $destination,
            'Date1' => $jalali,
            'Date2' => $jalali,
        ];
    }

    public function resultFrom(ApplicationInterface $account, mixed $response, array $previous): FeedResult
    {
        if (! $response instanceof Response || ! $response->successful()) {
            $why = $response instanceof Throwable ? $response->getMessage() : 'HTTP ' . ($response instanceof Response ? $response->status() : '?');
            throw new FeedFailed('Ravis request failed: ' . AccountRepository::redact($why, $account));
        }
        $raw = $response->json();

        if (! is_array($raw)) {
            throw new FeedFailed('Ravis invalid response');
        }

        // هر عضو = یک کلاس از یک پرواز (FlightNo + FlightDateTime)
        $grouped = [];
        foreach ($raw as $item) {
            if (! is_array($item) || empty($item['FlightNo']) || empty($item['FlightDateTime'])) {
                continue;
            }
            $departureAt = Carbon::parse((string) $item['FlightDateTime']);
            $flightKey = $item['FlightNo'] . '|' . $departureAt->format('Y-m-d H:i:s');
            $code = (string) ($item['ClassId'] ?? $item['Class'] ?? '');
            if ($code === '') {
                continue;
            }

            $seats = isset($item['CapLast']) && is_numeric($item['CapLast']) ? (int) $item['CapLast'] : null;
            $open = (int) ($item['Reservable'] ?? 0) === 1 && ($seats === null || $seats > 0);
            $price = isset($item['PriceView']) ? (int) $item['PriceView'] : null;
            $prev = $previous[$item['FlightNo'] . '|' . $departureAt->format('Y-m-d H:i') . '|' . $code] ?? null;

            $grouped[$flightKey]['flight_no'] = (string) $item['FlightNo'];
            $grouped[$flightKey]['departure_at'] = $departureAt->format('Y-m-d H:i:s');
            $grouped[$flightKey]['airline'] = ! empty($item['AirlineCode']) ? (string) $item['AirlineCode'] : null;
            $grouped[$flightKey]['type'] = 'Charter';
            $grouped[$flightKey]['classes'][$code] = [
                'code' => $code,
                'cap_raw' => $seats === null ? null : (string) $seats,
                'seats' => $seats,
                'status' => $open ? NiraCap::OPEN : NiraCap::FULL,
                'availability_price' => $price,
                'adult' => $price === null ? null : $price - (int) ($item['SrvPriceFinal'] ?? 0),
                'total' => $price,
                'commission_pct' => $price ? (int) round((int) ($item['SrvPriceFinal'] ?? 0) / $price * 100) : 0,
                'restricted' => ! empty($item['OnlyTour']) || ! empty($item['OnlyTwoWay']) || ! empty($item['OnlyPhone']),
                'child' => isset($item['PriceCHD']) ? (int) $item['PriceCHD'] : null,
                'infant' => isset($item['PriceINF']) ? (int) $item['PriceINF'] : null,
                'fare_checked_at' => now(),
                'price_changed' => $prev !== null && $prev['price'] !== null && $price !== null && $prev['price'] !== $price,
            ];
        }

        $flights = [];
        foreach ($grouped as $flight) {
            $flight['classes'] = array_values($flight['classes']);
            $flights[] = $flight;
        }

        return new FeedResult(json_encode($raw, JSON_UNESCAPED_UNICODE), $flights, 1);
    }

    /** تاریخ میلادی Y-m-d ⇒ شمسی بدون خط تیره (فرمت Date1/Date2 راویس، مثل 14041001) */
    public static function jalaliDate(string $date): string
    {
        return Jalalian::fromCarbon(Carbon::parse($date))->format('Ymd');
    }

    public function syncActiveRoutes(ApplicationInterface $account, array $routes): void
    {
    }

    public function routeState(ApplicationInterface $account, string $origin, string $destination): array
    {
        return ['factor' => 1.0, 'searches_7d' => 0, 'empty_streak' => 0];
    }

    public function recordRouteResult(ApplicationInterface $account, string $origin, string $destination, bool $found): void
    {
    }
}
