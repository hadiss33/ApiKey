<?php

namespace App\Services\OTA\Flights\Application\DTOs;

use App\Services\OTA\Flights\Domain\Entities\BookingResult;

/**
 * کپسوله کردن نتیجه نهایی درخواست رزرو پرواز (Book Result)
 * * در صورت موفقیت، این آبجکت حاوی یک موجودیت تمیز (BookingResult) خواهد بود که اطلاعات مسافران و PNR را دارد.
 */
final readonly class BookFlightResult
{
    /**
     * @param bool $status وضعیت نهایی صدور بلیت
     * @param BookingResult|false $booking موجودیت دامنه شامل اطلاعات کامل رزرو و بلیت‌ها (در صورت موفقیت)
     * @param array $rawResult پاسخ خام و دست‌نخورده از API تامین‌کننده
     * @param string|null $errorCode کد خطای داخلی یا خطای تامین‌کننده
     * @param string|null $errorMessage پیام خطای بازگشتی برای نمایش به کاربر یا لاگ
     */
    public function __construct(
        public bool                 $status,
        public BookingResult|false  $booking,
        public array                $rawResult,
        public ?string              $errorCode = null,
        public ?string              $errorMessage = null,
    ) {}
}