<?php

namespace App\Services\OTA\Flights\Domain\Entities;

/**
 * موجودیت بلیت مسافر (Passenger Ticket Entity)
 * * این موجودیت زیرمجموعه یک BookingResult است و اطلاعات اختصاصی بلیت و PNR 
 * مربوط به یک مسافر خاص در آن رزرو را نگهداری می‌کند.
 */
final readonly class PassengerTicket
{
    /**
     * @param string $servicePnr شماره رفرنس (PNR) اختصاصی نزد سرویس‌دهنده (مثلاً سپهر یا نیرا)
     * @param string $originalPnr شماره رفرنس (PNR) اصلی در سیستم خود ایرلاین (هواپیمایی)
     * @param string $localTicketNumber شماره بلیت ثبت شده در سیستم داخلی آژانس
     * @param string $originalTicketNumber شماره بلیت اصلی (Ticket Number) صادر شده توسط ایرلاین
     * @param string $flightNumber شماره پروازی که این بلیت برای آن صادر شده است
     */
    public function __construct(
        public string $servicePnr,
        public string $originalPnr,
        public string $localTicketNumber,
        public string $originalTicketNumber,
        public string $flightNumber,
    ) {}
}