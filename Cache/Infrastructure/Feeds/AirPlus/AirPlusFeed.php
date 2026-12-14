<?php

namespace App\Services\OTA\Cache\Infrastructure\Feeds\AirPlus;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\Contracts\BulkFeed;
use App\Services\OTA\Cache\Application\Contracts\VariantFeed;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Flights\Infrastructure\Providers\AirPlus\V1\AirPlusApi;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;

/**
 * کش چارتر خودمان، دقیقاً مثل یک تأمین‌کننده‌ی بیرونی: تنها راه تماس، واسط AirPlusApi است (هیچ کوئری روی جدول‌های
 * چارتر اینجا نیست)، پس اگر چارتر سرویس جدا شود فقط همان واسط عوض می‌شود.
 *
 * پاسخ خام = همان پاسخ سرویس چارتر ({items: [...]}) و خروجی جستجو با همان mapper واسط ساخته می‌شود.
 * قیمت به نوع کاربر بستگی دارد (variant). کشف مسیر با all_routes؛ سپس هر مسیر یک جستجوی بازه‌ای.
 */
final class AirPlusFeed implements BulkFeed, VariantFeed
{
    /** گروه درخواست‌دهنده‌ای که واسط برای هر variant انتظار دارد */
    private const GROUPS = ['passenger' => 'b2c', 'colleague' => 'b2b', 'internal' => 'base', 'agent' => 'agent'];

    private static ?bool $hasColumn = null;

    private string $variant = 'passenger';

    /** همان دسته‌بندی قیمت چارتر برای گروه کاربر */
    public static function variantFor(?string $group): string
    {
        return match ($group) {
            'base', 'b2e' => 'internal',
            'colleague', 'b2b' => 'colleague',
            'agent' => 'agent',
            default => 'passenger',
        };
    }

    /** مایگریشن ۰۰۰۰۰۵ اجرا شده؟ تا قبل از آن چارتر مثل قبل زنده است */
    public static function ready(): bool
    {
        return self::$hasColumn ??= Schema::hasColumn('ota_cache_slots', 'variant');
    }

    public function service(): string
    {
        return 'airplus';
    }

    public function variants(): array
    {
        return array_values((array) config('ota_cache.suppliers.airplus.variants', ['passenger', 'colleague', 'internal']));
    }

    public function withVariant(string $variant): static
    {
        $copy = clone $this;
        $copy->variant = isset(self::GROUPS[$variant]) ? $variant : 'passenger';

        return $copy;
    }

    public function discoversRoutes(): bool
    {
        return false; // مسیرها در همان دریافت بازه‌ای پیدا می‌شوند
    }

    public function discover(ApplicationInterface $account, string $from, string $to): array
    {
        return [];
    }

    /** چارتر خودمان جدول مسیر فعال ندارد؛ مسیرها هر بار از واسط می‌آیند */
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

    public function bulkEnabled(): bool
    {
        return self::ready();
    }

    public function bulkWindows(): array
    {
        return array_values((array) config('ota_cache.suppliers.airplus.bulk_windows', [[0, 7, 10], [8, 45, 30]]));
    }

    public function fetchRange(ApplicationInterface $account, string $from, string $to): array
    {
        $all = $this->search($account, ['all_routes' => true, 'datetime_start' => $from, 'datetime_end' => $to]);
        $pairs = [];
        foreach ($all['items'] as $item) {
            $origin = strtoupper((string) ($item['details']['origin']['iata'] ?? ''));
            $destination = strtoupper((string) ($item['details']['destination']['iata'] ?? ''));
            if ($origin !== '' && $destination !== '') {
                $pairs["{$origin}|{$destination}"] = [$origin, $destination];
            }
        }

        // جستجوی all_routes کلاس‌های تلفنی/تور را نمی‌دهد؛ پس هر مسیر مثل جستجوی کاربر گرفته می‌شود
        $routes = [];
        foreach ($pairs as [$origin, $destination]) {
            $found = $this->search($account, ['origin' => $origin, 'destination' => $destination, 'datetime_start' => $from, 'datetime_end' => $to]);
            foreach ($found['items'] as $item) {
                $date = substr((string) ($item['details']['datetime'] ?? ''), 0, 10);
                if ($date !== '') {
                    $routes["{$origin}|{$destination}|{$date}"][] = $item;
                }
            }
        }

        return ['routes' => $routes, 'requests' => count($pairs) + 1];
    }

    /** @return array<string, list<array>>  تاریخ ⇒ پروازهای یک مسیر در بازه (یک درخواست به واسط) */
    public function fetchRoute(ApplicationInterface $account, string $origin, string $destination, string $from, string $to): array
    {
        $found = $this->search($account, ['origin' => $origin, 'destination' => $destination, 'datetime_start' => $from, 'datetime_end' => $to]);
        $byDate = [];
        foreach ($found['items'] as $item) {
            $byDate[substr((string) ($item['details']['datetime'] ?? ''), 0, 10)][] = $item;
        }

        return $byDate;
    }

    public function refresh(ApplicationInterface $account, string $origin, string $destination, string $date, array $previous): FeedResult
    {
        $raw = $this->search($account, ['origin' => $origin, 'destination' => $destination, 'datetime_start' => $date, 'datetime_end' => $date]);

        return $this->result($raw['items'], $previous, 1);
    }

    public function resultFor(array $raw, array $previous): FeedResult
    {
        return $this->result($raw, $previous, 0);
    }

    /** پاسخی که جستجوی کاربر خودش گرفته (برای ذخیره بدون درخواست دوباره) */
    public function resultFromItems(array $items, array $previous): FeedResult
    {
        return $this->result($items, $previous, 0);
    }

    /** درخواست از واسط با گروه همین variant؛ @return array{items: array} */
    private function search(ApplicationInterface $account, array $data): array
    {
        $original = app()->bound('request') ? app('request') : null;
        $request = Request::create('/', 'GET');
        $request->attributes->set('branch', (int) $account->branch);
        $request->attributes->set('group', self::GROUPS[$this->variant]);
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');

        try {
            $result = AirPlusApi::sendRequest('search', $data + ['RawOnly' => true], 'flight', (int) $account->branch);
        } finally {
            if ($original) {
                app()->instance('request', $original);
                Facade::clearResolvedInstance('request');
            }
        }

        if ($result === true) {
            return ['items' => []];
        }
        if (! is_array($result) || ! isset($result['items']) || ! is_array($result['items'])) {
            $why = is_array($result) ? (string) ($result['code'] ?? $result['message'] ?? 'error') : (string) $result;
            throw new FeedFailed('AirPlus search failed: ' . mb_substr($why, 0, 200));
        }

        // مثل پاسخ JSON سرویس بیرونی: فقط آرایه
        return ['items' => json_decode(json_encode($result['items'], JSON_UNESCAPED_UNICODE), true)];
    }

    private function result(array $items, array $previous, int $requests): FeedResult
    {
        $items = json_decode(json_encode(array_values($items), JSON_UNESCAPED_UNICODE), true);
        $flights = [];
        foreach ($items as $item) {
            $number = mb_substr((string) ($item['details']['flight_number'] ?? ''), 0, 16);
            $datetime = (string) ($item['details']['datetime'] ?? '');
            if ($number === '' || $datetime === '') {
                continue;
            }
            $departure = Carbon::parse($datetime);
            $key = $number . '|' . $departure->format('Y-m-d H:i');
            // دو چارتر با یک شماره و ساعت = یک پرواز با کلاس‌های هر دو
            $flights[$key] ??= [
                'flight_no' => $number,
                'departure_at' => $departure->format('Y-m-d H:i:s'),
                'airline' => isset($item['details']['airline']['iata']) ? (string) $item['details']['airline']['iata'] : null,
                'type' => 'Charter',
                'classes' => [],
            ];

            foreach ($item['items'] ?? [] as $class) {
                $code = (string) ($class['item_id'] ?? '');
                if ($code === '') {
                    continue;
                }
                $adult = $class['financial']['adult'] ?? [];
                $capacity = (int) ($class['statistics']['capacity'] ?? 0);
                $total = (int) ($adult['total_fare'] ?? 0);
                $prev = $previous[$key . '|' . $code] ?? null;
                $commission = ! empty($adult['commissions']) && ! empty($adult['base_fare'])
                    ? (int) round(AirPlusApi::priceHandle($adult['base_fare'], $adult['commissions']) / $adult['base_fare'] * 100)
                    : 0;

                $flights[$key]['classes'][] = [
                    'code' => $code,
                    'cap_raw' => (string) max(0, $capacity),
                    'seats' => min(255, max(0, $capacity)),
                    'status' => ! empty($class['reservable']) && $capacity > 0 ? NiraCap::OPEN : NiraCap::FULL,
                    'availability_price' => $total,
                    'adult' => isset($adult['payable']) ? (int) $adult['payable'] : null,
                    'child' => isset($class['financial']['child']['payable']) ? (int) $class['financial']['child']['payable'] : null,
                    'infant' => isset($class['financial']['infant']['payable']) ? (int) $class['financial']['infant']['payable'] : null,
                    'total' => $total,
                    'commission_pct' => $commission,
                    'restricted' => ! empty($class['features']['is_phone']) || ! empty($class['features']['is_round_trip']),
                    'fare_checked_at' => now(),
                    'price_changed' => $prev !== null && $prev['price'] !== null && $prev['price'] !== $total,
                ];
            }
        }

        return new FeedResult(json_encode(['items' => $items], JSON_UNESCAPED_UNICODE), array_values($flights), $requests);
    }
}
