<?php

namespace App\Services\OTA\Flights\Domain\Repositories;

/**
 * قرارداد مخزن اطلاعات احراز هویت و دسترسی‌ها (Credentials)
 * این اینترفیس برای واکشی اطلاعات اتصال به وب‌سرویس‌ها استفاده می‌شود تا لایه دامنه 
 * نیازی به دانستن نحوه اتصال به دیتابیس نداشته باشد.
 */
interface FlightCredentialRepositoryInterface
{
    /**
     * دریافت تمام دسترسی‌های (Credentials) فعال API برای یک شعبه خاص.
     *
     * @param int|string $branch شناسه شعبه درخواست‌دهنده
     * @param string $service نام سرویس (مثلاً 'sepehr')
     * @return array آرایه‌ای از آبجکت‌های دسترسی
     */
    public function getByBranch(int|string $branch, string $service): array;

    /**
     * دریافت یک دسترسی مشخص بر اساس شناسه تامین‌کننده (Supplier ID).
     * * نکته: نوع خروجی عمداً به صورت منعطف (object|null) در نظر گرفته شده است، 
     * زیرا هر تامین‌کننده کلاس Credential اختصاصی خودش را دارد (مثلاً Sepehr → SepehrCredential).
     *
     * @param int $supplierId شناسه تامین‌کننده در سیستم
     * @param string $service نام سرویس
     * @return object|null آبجکت دسترسی مربوطه یا null در صورت عدم وجود
     */
    public function getBySupplier(int $supplierId, string $service): ?object;

    /**
     * دریافت دسترسی‌های هاب (شعبه پیش‌فرض/اصلی با شناسه ۱)
     * این متد به عنوان جایگزین (Fallback) زمانی که شعبه دسترسی اختصاصی ندارد استفاده می‌شود.
     *
     * @param string $service نام سرویس
     * @return array آرایه‌ای از آبجکت‌های دسترسی هاب
     */
    public function getHubCredentials(string $service): array;

    /**
     * دریافت فلگ base_online برای یک شعبه.
     * این فلگ مشخص می‌کند که آیا شعبه اجازه استفاده از دسترسی‌های عمومی (Hub) را دارد یا خیر.
     *
     * @param int $branchId شناسه شعبه
     * @return int|null مقدار وضعیت (معمولاً ۱ به معنای مجاز) یا null
     */
    public function getBranchBaseOnline(int $branchId): ?int;
}