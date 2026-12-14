<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن پارامترهای درخواست رزرو پرواز
 */
final readonly class BookFlightRequest
{
    /**
     * @param int $supplierId شناسه تامین‌کننده (مثلاً کد سپهر در دیتابیس)
     * @param int|string $branch شناسه شعبه ثبت‌کننده رزرو
     * @param array $bookingData داده‌های اصلی رزرو شامل اطلاعات مسافران که مستقیماً به پرووایدر ارسال می‌شود
     * @param array|false $subData داده‌های جانبی برای لاگ و پردازش‌های پس‌زمینه (lockId, origin, destination, departureDateTime, description)
     */
    public function __construct(
        public int         $supplierId,
        public int|string  $branch,
        public array       $bookingData,       
        public array|false $subData = false,   
    ) {}
}