<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

final class Fare
{
    public function __construct(
        public readonly PassengerFare $adult,
        public readonly ?PassengerFare $child,
        public readonly ?PassengerFare $infant,
        public readonly ?string $baggageWeight,
        public readonly ?string $baggagePieces,
        public readonly string $refundRules,   // CRCNRules خام
        public readonly string $eligibility,
    ) {
    }
}
