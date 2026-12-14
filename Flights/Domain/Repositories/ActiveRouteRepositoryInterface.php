<?php

namespace App\Services\OTA\Flights\Domain\Repositories;

/**
 * قرارداد مخزن مسیرهای فعال (Active Route Repository Interface)
 * این اینترفیس وظیفه بررسی و مدیریت مسیرهای پروازی مجاز و فعالِ هر تامین‌کننده را بر عهده دارد 
 * تا سیستم قبل از ارسال درخواست اضافی به API، از باز بودن مسیر اطمینان حاصل کند.
 */
interface ActiveRouteRepositoryInterface
{
    /**
     * بررسی وجود یک مسیر فعال برای یک تامین‌کننده در یک روز مشخص از هفته.
     *
     * @param int $supplierId شناسه تامین‌کننده در سیستم
     * @param int $originId شناسه لوکال فرودگاه مبدا
     * @param int $destinationId شناسه لوکال فرودگاه مقصد
     * @param string $dayOfWeek نام روز هفته به حروف انگلیسی (مثلاً 'monday')
     * @return object|null آبجکت اطلاعات مسیر در صورت فعال بودن، یا null در صورت بسته بودن مسیر
     */
    public function findRoute(int $supplierId, int $originId, int $destinationId, string $dayOfWeek): ?object;

    /**
     * درج یا به‌روزرسانی (Upsert) مسیرهای فعال.
     * این متد معمولاً هنگام همگام‌سازی (Sync) اطلاعات از سمت وب‌سرویس تامین‌کننده فراخوانی می‌شود.
     *
     * @param array $data آرایه حاوی اطلاعات کامل مسیر برای ذخیره‌سازی
     * @return void
     */
    public function upsert(array $data): void;
}