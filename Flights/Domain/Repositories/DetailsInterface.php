<?php

namespace App\Services\OTA\Flights\Domain\Repositories;

/**
 * قرارداد مخزن جزئیات و اطلاعات پایه (Details Interface)
 * این اینترفیس برای واکشی اطلاعات پایه‌ای سیستم (مانند اطلاعات فرودگاه‌ها) 
 * از دیتابیس بدون ایجاد وابستگی مستقیم به مدل‌های لاراول در لایه دامنه استفاده می‌شود.
 */
interface DetailsInterface
{
    /**
     * دریافت شناسه (ID) داخلی فرودگاه در دیتابیس لوکال بر اساس کد یاتا.
     *
     * @param string $IataCode کد سه‌حرفی و بین‌المللی فرودگاه (مثلاً THR برای مهرآباد)
     * @return int|null شناسه عددی فرودگاه در صورت یافت شدن، یا null در صورت عدم وجود
     */
    public function getAirportId(string $IataCode): int|null;

}