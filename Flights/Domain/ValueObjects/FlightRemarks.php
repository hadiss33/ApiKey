<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار ملاحظات پرواز (Flight Remarks Value Object)
 * قوانین خاص، الزامات و پیام‌های توضیحی مرتبط با شرایط یک پرواز.
 */
final readonly class FlightRemarks
{
    /**
     * @param bool $airlineSupplier آیا تامین‌کننده خودِ ایرلاین است؟
     * @param bool $tourRequirement الزام به خرید تور همراه با این پرواز
     * @param bool $oneWayRequirement این نرخ فقط برای خرید یک‌طرفه معتبر است
     * @param bool $roundtripRequirement این نرخ فقط برای خرید رفت‌وبرگشت معتبر است
     * @param bool $phoneRequirement نیاز به تماس تلفنی برای تایید این پرواز
     * @param string|false $description توضیحات متنی اضافی یا قوانین کنسلی خاص
     * @param bool $special نشانگر ویژه بودن پرواز (پیشنهاد ویژه یا شرایط خاص)
     * @param bool $warranty پرواز دارای گارانتی چارتری است
     */
    public function __construct(
        public bool         $airlineSupplier,
        public bool         $tourRequirement,
        public bool         $oneWayRequirement,
        public bool         $roundtripRequirement,
        public bool         $phoneRequirement,
        public string|false $description,
        public bool         $special,
        public bool         $warranty,
    ) {}
}