<?php

namespace App\Services\OTA\Flights\Domain\Entities;

/**
 * موجودیت نتیجه نهایی رزرو (Booking Result Entity)
 * * این کلاس اطلاعات کلان یک رزرو موفق (یا در حال بررسی) را نگهداری می‌کند.
 * شامل اطلاعات مسیر، رفرنس سیستم (PNR) و لیست بلیت‌های صادر شده برای مسافران است.
 */
final readonly class BookingResult
{
    /**
     * @param bool $status وضعیت کلی صدور رزرو (true = موفقیت‌آمیز)
     * @param string $localPnr شماره رفرنس (PNR) محلی که تامین‌کننده برای پیگیری به سیستم ما داده است
     * @param string $originIata کد سه‌حرفی یاتای فرودگاه مبدا
     * @param string $destinationIata کد سه‌حرفی یاتای فرودگاه مقصد
     * @param bool $originTerminal وضعیت مشخص بودن یا نبودن ترمینال مبدا
     * @param bool $destinationTerminal وضعیت مشخص بودن یا نبودن ترمینال مقصد
     * @param string $flightDateTime تاریخ و ساعت دقیق پرواز
     * @param string $description توضیحات تکمیلی یا پیام‌های مربوط به این رزرو
     * @param PassengerTicket[] $passengers لیست بلیت‌های صادر شده مسافران (آرایه‌ای از موجودیت‌های PassengerTicket)
     */
    public function __construct(
        public bool         $status,
        public string       $localPnr,
        public string       $originIata,
        public string       $destinationIata,
        public bool         $originTerminal,
        public bool         $destinationTerminal,
        public string       $flightDateTime,
        public string       $description,
        public array        $passengers,
    ) {}
}