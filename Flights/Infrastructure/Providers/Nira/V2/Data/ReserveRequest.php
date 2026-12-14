<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

final class ReserveRequest
{
    /**
     * @param list<Passenger> $passengers
     * @param list<string> $contacts موبایل و/یا ایمیل
     */
    public function __construct(
        public readonly string $origin,
        public readonly string $destination,
        public readonly string $departureDate,   // Y-m-d
        public readonly string $flightNo,
        public readonly string $class,
        public readonly bool $domestic,
        public readonly array $passengers,
        public readonly array $contacts,
    ) {
    }
}
