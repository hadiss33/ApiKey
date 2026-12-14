<?php

namespace App\Services\OTA\Cache\Infrastructure\Feeds\Nira;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * درخواست‌های نیرا روی WS1 (ستون url حساب) با OfficeUser/OfficePass؛ پارامترها دقیقاً همان کد زنده‌ی امروز
 * (NiraResultMapper). WS2 (data.url) فقط برای رزرو است و اینجا استفاده نمی‌شود.
 */
final class NiraClient
{
    public function __construct(private readonly int $timeout, private readonly int $discoveryTimeout = 120)
    {
    }

    /** AvailabilityFareJS: پروازها و کلاس‌های یک (مسیر، تاریخ) */
    public function availability(ApplicationInterface $account, string $airline, string $origin, string $destination, string $date): array
    {
        $data = $this->get($account, 'AvailabilityFareJS.jsp', $this->availabilityParams($airline, $origin, $destination, $date), false);

        return $this->checkAvailability($data);
    }

    /** همان درخواست availability داخل Http::pool (جستجوی هم‌زمان چند ایرلاین) */
    public function pooledAvailability(Pool $pool, string $as, ApplicationInterface $account, string $airline, string $origin, string $destination, string $date, ?int $timeout = null): void
    {
        $pool->as($as)->connectTimeout(5)->timeout($timeout ?? $this->timeout)->get(
            rtrim((string) $account->url, '/') . '/AvailabilityFareJS.jsp',
            ['OfficeUser' => $account->username, 'OfficePass' => $account->password] + $this->availabilityParams($airline, $origin, $destination, $date)
        );
    }

    public function availabilityFrom(ApplicationInterface $account, mixed $response): array
    {
        if (! $response instanceof Response || ! $response->successful()) {
            $why = $response instanceof Throwable ? $response->getMessage() : 'HTTP ' . ($response instanceof Response ? $response->status() : '?');
            throw new FeedFailed('Nira AvailabilityFareJS.jsp: ' . AccountRepository::redact($why, $account));
        }

        return $this->checkAvailability(self::decode($response->body()));
    }

    private function availabilityParams(string $airline, string $origin, string $destination, string $date): array
    {
        return [
            'AirLine' => $airline,
            'cbSource' => $origin,
            'cbTarget' => $destination,
            'DepartureDate' => $date,
            // مستند NRS این سه را ورودی AvailabilityFare می‌داند (سرویس بیرونی هم 1/0/0 می‌فرستد)
            'cbAdultQty' => 1,
            'cbChildQty' => 0,
            'cbInfantQty' => 0,
        ];
    }

    private function checkAvailability(array $data): array
    {
        if (! isset($data['AvailableFlights']) || ! is_array($data['AvailableFlights'])) {
            throw new FeedFailed('Nira AvailabilityFareJS: unexpected response');
        }

        return $data;
    }

    /** FareJS: نرخ یک کلاس (همان پارامترهای FareJS مستند). پاسخ خطا/بدون قیمت هرگز برنمی‌گردد تا کش نشود. */
    public function fare(ApplicationInterface $account, string $origin, string $destination, string $class, string $flightNo, string $date): array
    {
        $data = $this->get($account, 'FareJS.jsp', $this->fareParams($origin, $destination, $class, $flightNo, $date), true);

        if ($data === []) {
            throw new FeedFailed('Nira FareJS: empty response');
        }
        if (! self::isValidFare($data)) {
            throw new FeedFailed('Nira FareJS: error response');
        }

        return $data;
    }

    /**
     * FareJS چند کلاس به‌صورت هم‌زمان (Http::pool، دسته‌های کوچک تا به نیرا فشار نیاید).
     *
     * @param  array<int|string, array{origin:string, destination:string, class:string, flight_no:string, date:string}>  $tasks
     * @return array<int|string, array|null>  همان کلیدها؛ null = ناموفق/پاسخ خطا
     */
    public function fares(ApplicationInterface $account, array $tasks, int $concurrency = 4): array
    {
        $out = [];
        $url = rtrim((string) $account->url, '/') . '/FareJS.jsp';

        foreach (array_chunk($tasks, max(1, $concurrency), true) as $chunk) {
            try {
                // timeout روی هر درخواست خود pool گذاشته می‌شود؛ تنظیم Http::timeout() بیرونی به درخواست‌های pool نمی‌رسد
                $responses = Http::pool(function (Pool $pool) use ($chunk, $account, $url) {
                    foreach ($chunk as $key => $t) {
                        $params = ['OfficeUser' => $account->username, 'OfficePass' => $account->password]
                            + $this->fareParams($t['origin'], $t['destination'], $t['class'], $t['flight_no'], $t['date']);
                        $pool->as((string) $key)->connectTimeout(5)->timeout($this->timeout)->get($url, $params);
                    }
                });
            } catch (Throwable) {
                foreach ($chunk as $key => $_) {
                    $out[$key] = null;
                }
                continue;
            }

            foreach ($chunk as $key => $_) {
                $response = $responses[(string) $key] ?? null;
                $data = ($response instanceof Response && $response->successful()) ? self::decode($response->body()) : [];
                $out[$key] = self::isValidFare($data) ? $data : null;
            }
        }

        return $out;
    }

    /** پاسخ FareJS معتبر: بدون Error و دارای قیمت (سرویس بیرونی هم Error/خالی را رد می‌کند) */
    public static function isValidFare(array $data): bool
    {
        return $data !== [] && ! isset($data['Error']) && isset($data['AdultTotalPrice']);
    }

    private function fareParams(string $origin, string $destination, string $class, string $flightNo, string $date): array
    {
        return [
            'AirLine' => '*',
            'Route' => $origin . '-' . $destination,
            'RBD' => $class,
            'FlightNo' => $flightNo,
            'DepartureDate' => $date,
        ];
    }

    /**
     * NRSCWS ماژول Flights: همه‌ی پروازهای بازه (مبدأ، مقصد، زمان حرکت، شماره).
     *
     * @return list<array<string, mixed>>
     */
    public function flights(ApplicationInterface $account, string $from, string $to): array
    {
        $data = $this->get($account, 'NRSCWS.jsp', [
            'ModuleType' => 'SP',
            'ModuleName' => 'Flights',
            'FromDate' => $from,
            'ToDate' => $to,
        ], true, $this->discoveryTimeout);

        if (! isset($data['NRSFlights']) || ! is_array($data['NRSFlights'])) {
            throw new FeedFailed('Nira NRSCWS Flights: unexpected response');
        }

        return array_values($data['NRSFlights']);
    }

    private function get(ApplicationInterface $account, string $path, array $params, bool $convertEncoding, ?int $timeout = null): array
    {
        $url = rtrim((string) $account->url, '/') . '/' . $path;
        $params = ['OfficeUser' => $account->username, 'OfficePass' => $account->password] + $params;

        try {
            $response = Http::connectTimeout(5)->timeout($timeout ?? $this->timeout)->get($url, $params)->throw();
            $data = self::decode($response->body());
        } catch (Throwable $e) {
            throw new FeedFailed('Nira ' . $path . ': ' . AccountRepository::redact($e->getMessage(), $account));
        }

        return $data;
    }

    /**
     * JSON نیرا؛ پاسخ FareJS گاهی CP1256 است (توضیح عوارض فارسی). mb_convert 'auto' این را تشخیص نمی‌دهد،
     * پس مثل سرویس بیرونی: UTF-8 معتبر ⇒ همان؛ وگرنه iconv از CP1256؛ آخرین راه حذف بایت‌های خراب.
     */
    public static function decode(string $body): array
    {
        $body = trim($body);
        $data = mb_check_encoding($body, 'UTF-8') ? json_decode($body, true) : null;

        if (! is_array($data)) {
            $utf8 = mb_check_encoding($body, 'UTF-8') ? $body : (string) @iconv('CP1256', 'UTF-8//IGNORE', $body);
            $data = json_decode($utf8, true);
        }
        if (! is_array($data)) {
            $data = json_decode((string) preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $body), true);
        }

        return is_array($data) ? $data : [];
    }
}
