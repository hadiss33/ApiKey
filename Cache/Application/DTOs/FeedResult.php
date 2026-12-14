<?php

namespace App\Services\OTA\Cache\Application\DTOs;

/**
 * نتیجه‌ی جستجوی یک (مسیر، تاریخ): پاسخ خام دقیقاً همان‌طور که تأمین‌کننده داد + نسخه‌ی تجزیه‌شده برای آمار/زمان‌بندی.
 *
 * flights: list<array{
 *   flight_no: string, departure_at: string, airline: string|null, type: string,
 *   classes: list<array{code:string, cap_raw:string|null, seats:int|null, status:string, availability_price:int|null,
 *            adult:int|null, child:int|null, infant:int|null, fare_checked_at:\Illuminate\Support\Carbon|null, price_changed:bool,
 *            total?:int|null, commission_pct?:int, restricted?:bool}>
 * }>
 */
final class FeedResult
{
    /** @param  list<array<string, mixed>>  $flights */
    public function __construct(
        public readonly string $raw,
        public readonly array $flights,
        public readonly int $requests,
    ) {
    }
}
