<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن نتیجه نهایی جستجوی پرواز (Response DTO)
 * * این آبجکت داده‌های تمیز شده و خروجی خام سرویس‌دهنده را 
 * برای ارسال به لایه‌های بیرونی (مثل آداپتورها یا کنترلرها) نگه می‌دارد.
 */
final readonly class SearchFlightResult
{
    /**
     * @param array $Data داده‌های ساختاریافته نهایی شامل وضعیت، زمان و لیست پروازها (Information)
     * @param array $Result نتایج خام و پردازش‌نشده دریافت‌شده از تامین‌کنندگان (جهت لاگ یا دیباگ)
     */
    public function __construct(
        public array    $Data,
        public array     $Result,
    ) {}
}