<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن پارامترهای ورودی برای جستجوی پرواز (Request DTO)
 * * استفاده از این کلاس تضمین می‌کند که داده‌های ورودی به لایه Application
 * دارای تایپ (Type) معتبر هستند و هیچ پارامتر اضافی یا نامعتبری وارد سیستم نمی‌شود.
 */
final readonly class SearchFlightRequest
{
    /**
     * @param string $originIata کد سه‌حرفی یاتا برای مبدا (مثل THR)
     * @param string $destinationIata کد سه‌حرفی یاتا برای مقصد (مثل MHD)
     * @param string $departureDate تاریخ پرواز به میلادی (فرمت: Y-m-d)
     * @param int $adultCount تعداد مسافران بزرگسال
     * @param int $childCount تعداد مسافران کودک (۲ تا ۱۲ سال)
     * @param int $infantCount تعداد مسافران نوزاد (زیر ۲ سال)
     * @param int|string $branch شناسه شعبه درخواست‌دهنده (برای مدیریت دسترسی‌ها و مارک‌آپ)
     * @param bool $withDetails آیا جزئیات کامل فرودگاه برگردانده شود یا فقط کد IATA؟
     * @param bool $fetchSupplierWebserviceFlights آیا پروازهای وب‌سرویسیِ تامین‌کننده هم دریافت شود؟
     * @param array|false $supplierIds لیست شناسه‌های تامین‌کننده (فقط وقتی تامین‌کنندگان خاصی مد نظر باشند)
     */
    public function __construct(
        public string      $originIata,
        public string      $destinationIata,
        public string      $departureDate,     
        public int         $adultCount,
        public int         $childCount,
        public int         $infantCount,
        public int|string  $branch,
        public bool        $withDetails,
        public bool        $fetchSupplierWebserviceFlights = false,
        /** @var int[]|false $supplierIds فقط وقتی suppliers از بیرون inject می‌شند */
        public array|false $supplierIds = false,
    ) {}
}