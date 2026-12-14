<?php

namespace App\Services\OTA\Flights\Domain\Enums;

/**
 * مقادیر شمارشی نوع کابین پرواز (Cabin Type Enum)
 * این کلاس انواع کابین‌های پروازی موجود را استانداردسازی کرده و تبدیل آن‌ها 
 * به کدهای یاتا (IATA) و عناوین نمایشی فارسی را در یک مکان متمرکز مدیریت می‌کند.
 */
enum CabinType: string
{
    case Economy        = 'Economy';
    case EconomyPlus    = 'EconomyPlus';
    case PremiumEconomy = 'PremiumEconomy';
    case Business       = 'Business';
    case First          = 'First';
 
    /**
     * دریافت کد تک‌حرفی استاندارد یاتا (IATA) برای نوع کابین.
     * این کدها معمولاً برای ارسال به وب‌سرویس‌ها یا نمایش در بلیت استفاده می‌شوند.
     * * @return string کد یک حرفی (مثل Y برای اکونومی یا C برای بیزینس)
     */
    public function iata(): string
    {
        return match($this) {
            self::Economy        => 'Y',
            self::EconomyPlus    => 'E',
            self::PremiumEconomy => 'P',
            self::Business       => 'C',
            self::First          => 'F',
        };
    }
 
    /**
     * دریافت عنوان فارسی و قابل نمایش نوع کابین برای کاربر.
     * * @return string عنوان فارسی (مثل 'اکونومی' یا 'بیزینس کلاس')
     */
    public function titleFa(): string
    {
        return match($this) {
            self::Economy        => 'اکونومی',
            self::EconomyPlus    => 'اکونومی پلاس',
            self::PremiumEconomy => 'اکونومی ویژه',
            self::Business       => 'بیزینس کلاس',
            self::First          => 'فرست کلاس',
        };
    }
 
    /**
     * متد کارخانه (Factory Method) برای ساخت امنِ آبجکت از مقادیر دریافتی API.
     * اگر مقدار دریافتی از سمت وب‌سرویس در سیستم تعریف نشده باشد یا نامعتبر باشد، 
     * برای جلوگیری از خطای سیستمی، به صورت پیش‌فرض کابین Economy را برمی‌گرداند.
     * * @param string $value مقدار خام دریافتی از وب‌سرویس
     * @return self شیء معتبر از نوع کابین
     */
    public static function fromApiValue(string $value): self
    {
        return self::tryFrom($value) ?? self::Economy;
    }
}