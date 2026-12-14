<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

/** مسافر رزرو. کدهای کشور سه‌حرفی (countries.alpha3)؛ تاریخ‌ها میلادی Y-m-d. */
final class Passenger
{
    public function __construct(
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $gender,            // M | F
        public readonly string $birthDate,
        public readonly string $nationality = 'IRN',
        public readonly ?string $nationalCode = null,
        public readonly ?string $passportNumber = null,
        public readonly ?string $passportCountry = null,
        public readonly ?string $passportExpiry = null,
    ) {
    }
}
