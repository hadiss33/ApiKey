<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

/** خروجی ETR */
final class Ticket
{
    /**
     * @param list<Tax> $taxes
     * @param list<array<string, mixed>> $history
     * @param list<array<string, mixed>> $coupons
     */
    public function __construct(
        public readonly string $number,
        public readonly string $passengerName,
        public readonly string $passengerType,
        public readonly int $fare,
        public readonly int $totalPrice,
        public readonly ?int $commission,
        public readonly array $taxes,
        public readonly array $history,
        public readonly array $coupons,
        public readonly string $pnr = '',
    ) {
    }
}
