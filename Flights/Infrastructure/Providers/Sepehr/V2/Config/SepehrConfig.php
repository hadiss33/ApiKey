<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Config;

/**
 * کلاس پیکربندی وب‌سرویس سپهر (نسخه ۲)
 * این کلاس شامل تمامی مسیرهای API (Endpoints) برای پرواز، تور، اقامتگاه و همچنین مدیریت پیام‌های خطاست.
 */
class SepehrConfig
{
    // ─── Flight endpoints ───────────────────────────────────────────────────────

    /**
     * مسیرهای مربوط به سرویس پرواز (Flight)
     * شامل بخش‌های جستجوی ظرفیت، رزرو، استرداد، تغییرات برنامه و ...
     */
    public const ENDPOINTS = [
        // Availability (جستجوی ظرفیت و مسیرها)
        'SearchByRouteAndDate'        => '/api/Partners/Flight/Availability/V12/SearchByRouteAndDate',
        'GetByDateRangeWebservice_1'  => '/api/Partners/Flight/Availability/V12/DateRange/Webservice/GetRange1',
        'GetByDateRangeWebservice_2'  => '/api/Partners/Flight/Availability/V12/DateRange/Webservice/GetRange2',
        'GetByDateRangeWebservice_3'  => '/api/Partners/Flight/Availability/V12/DateRange/Webservice/GetRange3',
        'GetByDateRangeWebservice_4'  => '/api/Partners/Flight/Availability/V12/DateRange/Webservice/GetRange4',
        'GetByDateRangeWebservice_5'  => '/api/Partners/Flight/Availability/V12/DateRange/Webservice/GetRange5',
        'GetByDateRangeCharter'       => '/api/Partners/Flight/Availability/V12/DateRange/GetCharterFlights',
        'GetFlightCount'              => '/api/Partners/Flight/Availability/V12/DateRange/GetFlightCount',
        'GetActiveRoutesCharter'      => '/api/Partners/Flight/Availability/V12/ActiveRoutes/GetCharterActiveRoutes',
        'GetActiveRoutesWebservice'   => '/api/Partners/Flight/Availability/V12/ActiveRoutes/GetWebserviceActiveRoutes',
        'GetActiveRoutes'             => '/api/Partners/Flight/Availability/V16/GetActiveRoutes',

        // Availability V18 (جستجو و کش نمایشی؛ ماژول OTA/Cache)
        'SearchByRouteAndDate_V18'       => \App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Availability\SepehrV18Client::SEARCH_PATH,
        'GetAvailableOneWayFlights_V18'  => \App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Availability\SepehrV18Client::BULK_PATH,

        // Booking (فرآیند قفل کردن و رزرو نهایی)
        'Lock'                        => '/api/Partners/Flight/Booking/V10/Lock',
        'Book'                        => '/api/Partners/Flight/Booking/V10/Book',
        'ReleaseLock'                 => '/api/Partners/Flight/Booking/V9/ReleaseLock',

        // Refund (استرداد و لغو بلیط)
        'RetriveBooking'              => '/api/Partners/Flight/Refund/V3/RetrieveBooking',
        'GetPenalty'                  => '/api/Partners/Flight/Refund/V3/GetPenalty',
        'DoRefund'                    => '/api/Partners/Flight/Refund/V3/DoRefund',
        'RefundGetStatus'             => '/api/Partners/Flight/Refund/V3/GetStatus',

        // Changed Schedule (دریافت لیست مسافرانی که برنامه پروازی آن‌ها تغییر کرده است)
        'ChangedSchedulePassengersCharter'    => '/api/Partners/ChangedSchedulePassengers/V1/Charter/Get',
        'ChangedSchedulePassengersWebservice' => '/api/Partners/ChangedSchedulePassengers/V1/Webservice/Get',

        // Retrieve Booking (پیگیری وضعیت و تاریخچه رزروها)
        'BookGetStatus'               => '/api/Partners/Flight/RetrieveBooking/V1/GetStatus',
        'BookGetHistory'              => '/api/Partners/Flight/RetrieveBooking/V1/GetHistory',

        // Generic (موارد عمومی مانند استعلام موجودی و دریافت رویدادها)
        'CurrentBalance'              => '/api/Partners/Generic/V7/CurrentBalance',
        'GetActiveRoutesLegacy'       => '/api/Partners/Flight/Availability/V16/GetActiveRoutes',
        'EventRetrievalB2M'           => '/api/ThirdParties/EventRetrieval/B2M/V1/GetEvents',
        'EventRetrievalB2B'           => '/api/ThirdParties/EventRetrieval/B2B/V1/GetEvents',
        'FlightDeepLink'              => '/api/DeepLink/Flight/Availability/Oneway/SpecificFlight/V1',
    ];

    // ─── Tour endpoints ─────────────────────────────────────────────────────────

    /**
     * مسیرهای مربوط به سرویس تور (Tour)
     */
    public const TOUR_ENDPOINTS = [
        'GetContent'          => '/api/Hotel/GetContent/V2',
        'SearchByRouteAndDate'=> '/api/Partners/Tour/Availability/V2/SearchPackage',
        'Lock'                => '/api/Partners/Tour/Booking/V1/Lock',
        'Book'                => '/api/Partners/Tour/Booking/V1/Book',
    ];

    // ─── Accommodation endpoints ────────────────────────────────────────────────

    /**
     * مسیرهای مربوط به سرویس اقامتگاه و هتل (Accommodation)
     */
    public const ACCOMMODATION_ENDPOINTS = [
        'get_content'           => '/api/Hotel/GetContent/V3',
        'search_by_city_and_date' => '/api/Partners/Hotel/Availability/V3/SearchByCityAndDate',
        'get_by_date_range'     => '/api/Partners/Hotel/Availability/V3/GetByDateRange',
        'lock'                  => '/api/Partners/Hotel/Booking/V4/Lock',
        'book'                  => '/api/Partners/Hotel/Booking/V4/Book',
        'get_status'            => '/api/Partners/Hotel/RetrieveBooking/V1/GetStatus',
    ];

    // ─── Error messages ─────────────────────────────────────────────────────────

    /**
     * نگاشت کدهای خطای دریافتی از تامین‌کننده به پیام‌های خطای فارسی و خوانا برای کاربر
     */
    public const ERROR_MESSAGES = [
        'Error1001-FlightNotFound'           => 'پروازی با اطلاعات درخواستی پیدا نشد.',
        'Error1002-NoEnoughSeatAvailable'    => 'تعداد صندلی درخواستی در پرواز موجود نمی باشد.',
        'Error1003-NoEnoughSeatAvailable'    => 'تعداد صندلی درخواستی در پرواز موجود نمی باشد.',
        'Error1004-NoEnoughCredit'           => 'باقی مانده اعتبار حساب برای انجام این رزرو کافی نیست.',
        'Error1005-CreditDueDateReached'     => 'مهلت پرداخت بدهی به اتمام رسیده است.',
        'Error1006-FareNotFound'             => 'کلاس پروازی با اسم fare درخواستی پیدا نشد.',
        'Error1007-DuplicateClientPnr'       => 'YourLocalInventoryPnr تکراری است.',
        'Error1008-PenaltyIsNotDefinedException' => 'جریمه توسط تامین کننده تعریف نشده است.',
        'Error1009-PenaltyMismatchException' => 'مبلغ جریمه ارسال شده مطابقت ندارد.',
        'Error1010-LockReleased'             => 'قفل رزرو آزاد شده است.',
        'Error1011-FlightTimeMismatch'       => 'ساعت پرواز مطابقت ندارد.',
        'Error1012-ForbiddenNationality'     => 'پذیرش این اتباع در این مسیر ممنوع است.',
        'Error1013-FlightLockCountLimit'     => 'حداکثر 9 صندلی قابل قفل است.',
        'Exception'                          => 'خطای نامشخص.',
    ];

    /**
     * دریافت مسیر API (Endpoint) مربوط به پرواز بر اساس نام آن.
     * اگر متد درخواستی در آرایه یافت نشود، یک استثنا (Exception) پرتاب می‌شود.
     *
     * @param string $method نام متد یا عملیات (مثلا 'SearchByRouteAndDate')
     * @return string آدرس کامل Endpoint
     * @throws \InvalidArgumentException
     */
    public static function getEndpoint(string $method): string
    {
        return self::ENDPOINTS[$method]
            ?? throw new \InvalidArgumentException("Unknown Sepehr endpoint: {$method}");
    }

    /**
     * دریافت پیام خطای معادل فارسی بر اساس کلید خطا.
     * اگر کلید خطا در آرایه تعریف نشده باشد، پیام خطای پیش‌فرض (Exception) برگردانده می‌شود.
     *
     * @param string $errorKey کلید خطای دریافتی (مثلا 'Error1004-NoEnoughCredit')
     * @return string پیام خطای فارسی
     */
    public static function getErrorMessage(string $errorKey): string
    {
        return self::ERROR_MESSAGES[$errorKey] ?? self::ERROR_MESSAGES['Exception'];
    }

    /**
     * بررسی می‌کند که آیا Endpoint درخواستی برای ارسال اطلاعات نیاز به کپسوله‌سازی (Wrapper) هویتی دارد یا خیر.
     * * @param string $method نام متد
     * @return bool نتیجه بررسی به صورت مقدار بولین (True/False)
     */
    public static function usesCredentialWrapper(string $method): bool
    {
        return in_array($method, ['BookGetStatus', 'BookGetHistory']);
    }
}