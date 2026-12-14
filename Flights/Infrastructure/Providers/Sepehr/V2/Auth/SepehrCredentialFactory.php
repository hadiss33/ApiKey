<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Auth;

/**
 * مسئول ساخت نمونه‌های SepehrCredential
 * از داده‌های خام دریافت‌شده از دیتابیس.
 *
 * این کلاس جزئیات تبدیل رکوردهای جدول application_interface
 * به آبجکت‌های قابل استفاده در Provider سپهر را مدیریت می‌کند.
 */
class SepehrCredentialFactory
{
    /**
     * تبدیل یک رکورد دیتابیس به شیء SepehrCredential.
     *
     * عملیات انجام‌شده:
     * - استخراج تنظیمات JSON از ستون data
     * - تعیین فعال بودن Nira
     * - تشخیص Hub بودن تامین‌کننده
     * - هش کردن رمز عبور برای استفاده در وب‌سرویس سپهر
     *
     * @param object $row رکورد دریافت‌شده از دیتابیس
     *
     * @return SepehrCredential
     */
    public function fromRow(object $row): SepehrCredential
    {
        // استخراج تنظیمات ذخیره‌شده در ستون data
        $data = $row->data ? json_decode($row->data, true) : [];

        // مشخص می‌کند این تامین‌کننده قابلیت Nira را دارد یا خیر
        $hasNira = (bool) ($data['nira'] ?? false);

        // شعبه 1 به عنوان Hub شناخته می‌شود
        $isHub = ($row->branch == 1);

        return new SepehrCredential(
            id: $row->id,
            supplierObjectId: $row->object,
            branch: $row->branch,
            url: $row->url,
            username: $row->username,

            // وب‌سرویس سپهر رمز عبور را به صورت MD5 دریافت می‌کند
            hashedPassword: md5($row->password),

            hasNira: $hasNira,
            isHub: $isHub,
        );
    }

    /**
     * تبدیل مجموعه‌ای از رکوردها به آرایه‌ای از Credentialها.
     *
     * @param iterable $rows لیست رکوردهای دیتابیس
     *
     * @return SepehrCredential[]
     */
    public function fromRows(iterable $rows): array
    {
        return array_map(
            fn ($row) => $this->fromRow($row),
            [...$rows]
        );
    }
}