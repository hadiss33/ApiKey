<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

/** نرخ یک گروه سنی */
final class PassengerFare
{
    /** @param list<Tax> $taxes */
    public function __construct(
        public readonly int $fare,
        public readonly int $total,
        public readonly array $taxes,
    ) {
    }

    public function taxTotal(): int
    {
        return array_sum(array_map(fn (Tax $tax) => $tax->amount, $this->taxes));
    }

    /** fare + مالیات‌ها = total؛ false یعنی پاسخ کامل خوانده نشده */
    public function isConsistent(): bool
    {
        return $this->fare + $this->taxTotal() === $this->total;
    }
}
