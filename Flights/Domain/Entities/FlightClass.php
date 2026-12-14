<?php

namespace App\Services\OTA\Flights\Domain\Entities;

use App\Services\OTA\Flights\Domain\ValueObjects\Baggage;
use App\Services\OTA\Flights\Domain\ValueObjects\BookingPolicy;
use App\Services\OTA\Flights\Domain\ValueObjects\Financial;
use App\Services\OTA\Flights\Domain\ValueObjects\FlightRemarks;

/**
 * موجودیت کلاس پروازی (Flight Class Entity)
 * اطلاعات نرخی، ظرفیت و قوانین مرتبط با یک کلاس خاص از یک پرواز را نگهداری می‌کند.
 */
final readonly class FlightClass
{
    /**
     * @param bool $flightStatus وضعیت فعال بودن کلاس پروازی
     * @param bool $reservable آیا قابلیت رزرو دارد؟
     * @param string $status وضعیت ظرفیت ('reservable' | 'full' | 'canceled')
     * @param string|false $cancelationPolicy قوانین کنسلی (به صورت رشته متنی در صورت وجود)
     * @param BookingPolicy|false $bookingPolicy سیاست‌ها و قوانین رزرو
     * @param array $supplier اطلاعات تامین‌کننده اصلی
     * @param array $systemSupplier اطلاعات تامین‌کننده در سیستم داخلی
     * @param string $flightId شناسه یکتای پرواز/کلاس نزد تامین‌کننده (BookingCode)
     * @param string|false $fareName نام کلاس نرخی
     * @param array $cabinType اطلاعات نوع کابین (مثلاً ['iata' => 'Y', 'title' => [...]])
     * @param int|false $availableSeat تعداد صندلی خالی موجود
     * @param bool $rules وجود یا عدم وجود قوانین خاص
     * @param Financial $financial شیء مقدار شامل تمام اطلاعات قیمتی و مالی
     * @param array $baseData دیتای پایه یا خام کلاس
     * @param Baggage $baggage شیء مقدار شامل قوانین بار مجاز
     * @param FlightRemarks|false $inboundRemarks توضیحات پرواز برگشت (در صورت وجود)
     * @param BookingPolicy|false $outboundPolicy سیاست‌های پرواز رفت
     */
    public function __construct(
        public bool                 $flightStatus,
        public bool                 $reservable,
        public string               $status,           
        public string|false         $cancelationPolicy,
        public BookingPolicy|false  $bookingPolicy,
        public array                $supplier,
        public array                $systemSupplier,
        public string               $flightId,         
        public string|false         $fareName,
        public array                $cabinType,        
        public int|false            $availableSeat,
        public bool                 $rules,
        public Financial            $financial,
        public array                $baseData,
        public Baggage              $baggage,
        public FlightRemarks|false  $inboundRemarks,
        public BookingPolicy|false  $outboundPolicy,
    ) {}
}