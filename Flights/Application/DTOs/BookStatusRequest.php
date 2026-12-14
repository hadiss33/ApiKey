<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن درخواست استعلام وضعیت رزرو
 * * این آبجکت برای زمانی استفاده می‌شود که می‌خواهیم بدانیم آیا بلیت مسافر در سیستم تامین‌کننده 
 * با موفقیت صادر شده است یا خیر (مثلاً در صورت قطعی اینترنت یا تایم‌اوت شدن درخواست اولیه).
 */
final readonly class BookStatusRequest
{
    /**
     * @param int $supplierId شناسه تامین‌کننده در دیتابیس لوکال
     * @param int|string $branch شناسه شعبه
     * @param string $localInventoryPnr شماره رفرنس یا PNR محلی که تامین‌کننده برای پیگیری به ما داده است
     */
    public function __construct(
        public int         $supplierId,
        public int|string  $branch,
        public string      $localInventoryPnr,
    ) {}
}