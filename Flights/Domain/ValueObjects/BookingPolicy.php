<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار سیاست‌های رزرو (Booking Policy Value Object)
 * قوانین و محدودیت‌های سمت تامین‌کننده برای رزرو این کلاس پروازی را مشخص می‌کند.
 */
final readonly class BookingPolicy
{
    /**
     * @param bool $restrictedForTour محدود بودن پرواز فقط برای تورهای مسافرتی
     * @param bool $returningFlightMustNotEqualToAnyFlight پرواز برگشت نباید مشابه هیچ پرواز دیگری باشد
     * @param bool $returningFlightMustEqualToAnyFlight پرواز برگشت باید مشابه یک پرواز دیگر باشد
     * @param bool $restrictedReturningBySameAirline الزام به برگشت با همان ایرلاین پرواز رفت
     * @param array|false $returningFlightMustEqualList لیست پروازهایی که برگشت باید یکی از آن‌ها باشد
     * @param array|false $returningFlightMustNotEqualList لیست پروازهایی که برگشت نباید هیچ‌کدام از آن‌ها باشد
     * @param int $fareMinStayDays حداقل روزهای اقامت مجاز برای این نرخ پروازی
     * @param int $fareMaxStayDays حداکثر روزهای اقامت مجاز برای این نرخ پروازی
     * @param int|false $returnFlightSupplierId شناسه تامین‌کننده الزامی برای پرواز برگشت (در صورت وجود محدودیت)
     */
    public function __construct(
        public bool         $restrictedForTour,
        public bool         $returningFlightMustNotEqualToAnyFlight,
        public bool         $returningFlightMustEqualToAnyFlight,
        public bool         $restrictedReturningBySameAirline,
        public array|false  $returningFlightMustEqualList,
        public array|false  $returningFlightMustNotEqualList,
        public int          $fareMinStayDays,
        public int          $fareMaxStayDays,
        public int|false    $returnFlightSupplierId,
    ) {}
}