<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

final class Flight
{
    /** @param list<FlightClass> $classes */
    public function __construct(
        public readonly string $airline,
        public readonly string $flightNo,
        public readonly string $origin,
        public readonly string $destination,
        public readonly string $departureAt,
        public readonly ?string $arrivalAt,
        public readonly ?string $aircraft,
        public readonly array $classes,
    ) {
    }
}
