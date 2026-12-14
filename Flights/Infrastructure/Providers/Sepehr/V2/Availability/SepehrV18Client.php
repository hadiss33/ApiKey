<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Availability;

/**
 * درخواست‌های Availability نسخه‌ی ۱۸ سپهر (فقط ساخت آدرس و بدنه؛ ارسال با فراخوان است تا بتواند هم‌زمان بفرستد).
 * فقط برای نمایش/کش؛ لاک و رزرو همان V1 است.
 */
final class SepehrV18Client
{
    public const SEARCH_PATH = '/api/Partners/Flight/Availability/V18/SearchByRouteAndDate';

    public const BULK_PATH = '/api/Partners/Flight/BulkAvailability/V18/GetAvailableOneWayFlights';

    public static function url(string $supplierUrl, string $path): string
    {
        return rtrim($supplierUrl, '/') . $path;
    }

    /** بدنه‌ی SearchByRouteAndDate یک‌طرفه (یک مسیر، یک تاریخ) */
    public static function searchBody(string $username, string $password, string $origin, string $destination, string $date, string $flightSource): array
    {
        return [
            'Username' => $username,
            'Password' => md5($password),
            'OriginDestinationOptionList' => [[
                'OriginIataCode' => $origin,
                'DestinationIataCode' => $destination,
                'FlightDate' => $date,
            ]],
            'FlightSource' => $flightSource,
            'FetchFlightsThatAreRestrictedForTour' => false,
            'FetchClosedFlights' => false,
            'Culture' => 'fa-IR',
        ];
    }

    /** بدنه‌ی GetAvailableOneWayFlights: همه‌ی مسیرهای یک بازه‌ی تاریخ، هر صفحه تا ۱۰۰۰ پرواز */
    public static function bulkBody(string $username, string $password, string $from, string $to, string $flightSource, int $page): array
    {
        return [
            'Username' => $username,
            'Password' => md5($password),
            'FromDate' => $from,
            'ToDate' => $to,
            'FlightSource' => $flightSource,
            'PageNumber' => $page,
            'Culture' => 'fa-IR',
        ];
    }
}
