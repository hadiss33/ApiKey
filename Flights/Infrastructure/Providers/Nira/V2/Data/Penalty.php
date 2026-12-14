<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data;

/** خروجی NRSPenalty / NRSPenaltyNow برای یک بلیط */
final class Penalty
{
    /** @param array<string, int> $refundedTaxes کد مالیات => مبلغ برگشتی */
    public function __construct(
        public readonly int $penalty,
        public readonly int $refundedFare,
        public readonly int $refundedAmount,
        public readonly array $refundedTaxes,
        public readonly int $percent,
        public readonly bool $seatCancelled,
    ) {
    }

    /** LP جدا فرستاده می‌شود */
    public function lp(): int
    {
        return $this->refundedTaxes['LP'] ?? 0;
    }

    /** KU ورودی ETRefund = جمع مالیات‌های برگشتی غیر از LP */
    public function ku(): int
    {
        return array_sum($this->refundedTaxes) - $this->lp();
    }
}
