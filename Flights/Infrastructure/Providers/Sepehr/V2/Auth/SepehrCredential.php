<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Auth;

/**
 * نگهدارنده اطلاعات احراز هویت (Credential) سرویس سپهر.
 *
 * این کلاس اطلاعات مورد نیاز برای اتصال به وب‌سرویس سپهر
 * را در خود نگهداری می‌کند و بر اساس نوع متد درخواستی،
 * ساختار مناسب اطلاعات ورود را تولید می‌کند.
 */
final readonly class SepehrCredential
{
    public function __construct(
        public int $id,

        // شناسه رکورد supplier در جدول application_interface
        public int $supplierObjectId,

        // شناسه شعبه
        public int $branch,

        // آدرس وب‌سرویس سپهر
        public string $url,

        // نام کاربری وب‌سرویس
        public string $username,

        // رمز عبور هش شده (MD5)
        public string $hashedPassword,

        // مشخص می‌کند این تامین‌کننده از نایرا استفاده می‌کند یا خیر
        public bool $hasNira,

        // مشخص می‌کند تامین‌کننده از نوع Hub است یا خیر
        public bool $isHub,
    ) {}

    /**
     * تولید پارامترهای احراز هویت متناسب با متد وب‌سرویس.
     *
     * برخی متدهای سپهر اطلاعات ورود را داخل کلید Credential
     * دریافت می‌کنند و برخی دیگر به صورت مستقیم Username و Password
     * را در ریشه درخواست انتظار دارند.
     *
     * نمونه خروجی حالت اول:
     * [
     *     'Credential' => [
     *         'Username' => '...',
     *         'Password' => '...',
     *     ]
     * ]
     *
     * نمونه خروجی حالت دوم:
     * [
     *     'Username' => '...',
     *     'Password' => '...',
     * ]
     *
     * @param string $method نام متد وب‌سرویس
     *
     * @return array پارامترهای احراز هویت متناسب با متد
     */
    public function buildParams(string $method): array
    {
        // بررسی می‌کنیم که متد موردنظر از ساختار Credential Wrapper
        // برای دریافت اطلاعات احراز هویت استفاده می‌کند یا خیر.
        if (\App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Config\SepehrConfig::usesCredentialWrapper($method)) {
            return [
                'Credential' => [
                    'Username' => $this->username,
                    'Password' => $this->hashedPassword,
                ]
            ];
        }

        // در غیر این صورت اطلاعات احراز هویت مستقیماً
        // در سطح اول درخواست قرار می‌گیرند.
        return [
            'Username' => $this->username,
            'Password' => $this->hashedPassword,
        ];
    }
}