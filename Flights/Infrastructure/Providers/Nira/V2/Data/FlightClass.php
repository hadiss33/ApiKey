<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

final class FlightClass
{
    public function __construct(
        public readonly string $code,
        public readonly string $cap,
        public readonly string $status,   // open | full | cancelled (NiraCap)
        public readonly ?int $seats,      // 9 یعنی «۹ یا بیشتر»
        public readonly ?int $price,      // null = بدون قیمت («-» یا «0»)
        public readonly ?string $currency,
    ) {
    }

    /** طبق مستند فقط برای کلاس قابل فروش باید Fare استعلام شود */
    public function isSellable(int $passengers = 1): bool
    {
        return $this->status === 'open' && ($this->seats === null || $this->seats >= $passengers);
    }
}
