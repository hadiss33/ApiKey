<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار توقف پروازی (Stopover Value Object)
 * اطلاعات یک توقف (Layover) در پروازهای غیرمستقیم.
 */
final readonly class Stopover
{
    /**
     * @param string $airportIata کد فرودگاهی که پرواز در آن توقف دارد
     * @param int $stopDurationMinutes مدت زمان توقف به دقیقه
     * @param string $arrivalDateTime تاریخ و ساعت رسیدن پرواز به فرودگاه توقف
     * @param string $departureDateTime تاریخ و ساعت خروج پرواز از فرودگاه توقف
     */
    public function __construct(
        public string $airportIata,
        public int    $stopDurationMinutes,
        public string $arrivalDateTime,
        public string $departureDateTime,
    ) {}
}