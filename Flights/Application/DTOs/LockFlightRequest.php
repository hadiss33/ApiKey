<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن درخواست قفل صندلی (Lock)
 * مرحله‌ای که صندلی برای کاربر رزرو موقت می‌شود تا اطلاعات مسافران را تکمیل کند.
 */
final readonly class LockFlightRequest
{
    /**
     * @param array $lockData پارامترهای مورد نیاز تامین‌کننده برای قفل کردن پرواز (کد کلاس، کد پرواز و...)
     * @param int $supplierId شناسه تامین‌کننده
     * @param int|string $branch شناسه شعبه
     */
    public function __construct(
        public array       $lockData,
        public int         $supplierId, 
        public int|string  $branch,     
    ) {}
}