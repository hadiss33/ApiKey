<?php

namespace App\Services\OTA\Flights\Domain\Entities;

use App\Services\OTA\Flights\Domain\Enums\FlightRoute;
use App\Services\OTA\Flights\Domain\Enums\FlightType;
use App\Services\OTA\Flights\Domain\ValueObjects\FlightRemarks;
use App\Services\OTA\Flights\Domain\ValueObjects\Stopover;

/**
 * موجودیت اصلی پرواز (Flight Entity)
 * این کلاس اطلاعات پایه و ساختاری یک پرواز را نگه می‌دارد.
 */
final readonly class Flight
{
    /**
     * @param string $service نام سرویس‌دهنده (مثلاً 'sepehr')
     * @param int $serviceId شناسه سرویس در سیستم
     * @param int $serviceBranch شناسه شعبه
     * @param string $displayableService نام قابل نمایش سرویس برای کاربر
     * @param bool $verified وضعیت تایید پرواز
     * @param FlightType $flightType نوع پرواز (سیستمی یا چارتری)
     * @param FlightRoute $flightRoute مسیر پرواز (داخلی یا خارجی)
     * @param string $flightNumber شماره پرواز
     * @param array $origin اطلاعات مبدا (شامل iata و وضعیت ترمینال: ['iata' => [...], 'terminal' => bool])
     * @param array $destination اطلاعات مقصد با ساختار مشابه مبدا
     * @param string $departureDateTime تاریخ و ساعت حرکت
     * @param string $arrivalDateTime تاریخ و ساعت رسیدن
     * @param int $duration مدت زمان پرواز (معمولاً به دقیقه)
     * @param array $aircraft اطلاعات هواپیما
     * @param array $airline اطلاعات ایرلاین
     * @param FlightRemarks $remarks قوانین و توضیحات کلی پرواز
     * @param array|false $returningFlight اطلاعات پرواز برگشت (در صورت وجود)
     * @param Stopover[]|false $steps لیست توقف‌های مسیر (برای پروازهای غیرمستقیم)
     * @param FlightClass[] $classes لیست کلاس‌های پروازی موجود برای این پرواز
     */
    public function __construct(
        public string              $service,           
        public int                 $serviceId,
        public int                 $serviceBranch,
        public string              $displayableService,
        public bool                $verified,
        public FlightType          $flightType,
        public FlightRoute         $flightRoute,
        public string              $flightNumber,
        public array               $origin,            
        public array               $destination,
        public string              $departureDateTime,
        public string              $arrivalDateTime,
        public int                 $duration,
        public array               $aircraft,
        public array               $airline,
        public FlightRemarks       $remarks,
        public array|false         $returningFlight,
        public array|false         $steps,
        public array               $classes,
    ) {}
}