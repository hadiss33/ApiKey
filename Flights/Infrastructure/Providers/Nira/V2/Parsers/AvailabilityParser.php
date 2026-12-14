<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers;

use App\Services\OTA\Cache\Domain\NiraCap;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Flight;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\FlightClass;

final class AvailabilityParser
{
    /**
     * @param  string|null  $date  Y-m-d؛ مستند می‌گوید تاریخ خروجی باید با درخواست مقایسه شود
     * @return list<Flight>
     */
    public static function parse(array $data, string $airline, ?string $date = null): array
    {
        $flights = [];

        foreach (Value::rows($data['AvailableFlights'] ?? null) as $row) {
            $departure = Value::string($row['DepartureDateTime'] ?? null);
            if ($date !== null && ! str_starts_with($departure, $date)) {
                continue;
            }

            $classes = [];
            foreach (Value::rows($row['ClassesStatus'] ?? null) as $class) {
                $code = Value::string($class['FlightClass'] ?? null);
                $cap = Value::string($class['Cap'] ?? null);
                if ($code === '' || $cap === '') {
                    continue;
                }
                $status = NiraCap::parse($cap);
                $price = Value::money($class['Price'] ?? null);

                $classes[] = new FlightClass(
                    $code,
                    $cap,
                    $status['status'],
                    $status['seats'],
                    $price !== null && $price > 0 ? $price : null,
                    Value::string($class['CurrencyCode'] ?? null) ?: null,
                );
            }

            $owner = Value::string($row['Airline'] ?? null);

            $flights[] = new Flight(
                $owner === '' || $owner === '*' ? $airline : $owner,
                Value::string($row['FlightNo'] ?? null),
                Value::string($row['Origin'] ?? null),
                Value::string($row['Destination'] ?? null),
                $departure,
                Value::string($row['ArrivalDateTime'] ?? null) ?: null,
                Value::string($row['AircraftTypeCode'] ?? $row['AircraftCode'] ?? null) ?: null,
                $classes,
            );
        }

        return $flights;
    }
}
