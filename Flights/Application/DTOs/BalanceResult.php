<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن نتیجه استعلام موجودی (Balance)
 * * این آبجکت برای نمایش میزان اعتبار آژانس نزد تامین‌کننده استفاده می‌شود.
 */
final readonly class BalanceResult
{
    /**
     * @param bool $status وضعیت موفقیت استعلام موجودی
     * @param int $remainedCredit مقدار اعتبار یا موجودی باقیمانده به صورت عددی
     * @param string $currencyCode واحد پول موجودی (مثلاً IRR برای ریال)
     * @param int $time تایم‌استمپ (Timestamp) لحظه استعلام جهت کشینگ یا لاگ
     */
    public function __construct(
        public bool     $status,
        public int      $remainedCredit,
        public string   $currencyCode,
        public int      $time,
    ) {}
}