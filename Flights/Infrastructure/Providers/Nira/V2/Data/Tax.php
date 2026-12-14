<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

final class Tax
{
    public function __construct(
        public readonly string $code,
        public readonly int $amount,
        public readonly string $titleEn = '',
        public readonly string $titleFa = '',
    ) {
    }
}
