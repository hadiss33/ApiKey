<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن نتیجه همگام‌سازی مسیرهای فعال (Active Routes Sync)
 * * این خروجی نشان می‌دهد که چه مسیرهایی با موفقیت در دیتابیس به‌روز شدند و چه مواردی نیاز به بررسی دارند.
 */
final readonly class ActiveRoutesResult
{
    /**
     * @param bool $status وضعیت کلی اجرای همگام‌سازی
     * @param array $unsubmittedItems لیست مسیرهایی که به دلیل عدم وجود فرودگاه در دیتابیس لوکال، ثبت نشدند
     */
    public function __construct(
        public bool   $status,
        public array  $unsubmittedItems,
    ) {}
}