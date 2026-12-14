<?php

namespace App\Services\OTA\Cache\Domain;

/**
 * پله‌ی زمانی یک تاریخ پرواز (چند روز تا پرواز) و فاصله‌ی پیش‌فرض به‌روزرسانی آن. خالص، بدون Laravel.
 */
final class Tier
{
    public function __construct(
        public readonly int $fromDay,
        public readonly int $toDay,
        public readonly int $minutes,
    ) {
    }

    /**
     * @param  list<array{0:int,1:int,2:int}>  $tiers
     */
    public static function for(int $daysAhead, array $tiers): ?self
    {
        if ($daysAhead < 0) {
            return null;
        }

        foreach ($tiers as [$from, $to, $minutes]) {
            if ($daysAhead >= $from && $daysAhead <= $to) {
                return new self((int) $from, (int) $to, (int) $minutes);
            }
        }

        return null; // بیرون از پهنای کش
    }
}
