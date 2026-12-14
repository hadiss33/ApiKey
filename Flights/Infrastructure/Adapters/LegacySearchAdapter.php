<?php

namespace App\Services\OTA\Flights\Infrastructure\Adapters;

use App\Services\OTA\Flights\Application\DTOs\SearchFlightResult;
use App\Services\OTA\Flights\Domain\Entities\Flight;
use App\Services\OTA\Flights\Domain\Entities\FlightClass;
use App\Services\OTA\Flights\Domain\ValueObjects\Financial;
use App\Services\OTA\Flights\Domain\ValueObjects\FarePrice;
use App\Services\OTA\Flights\Domain\ValueObjects\Baggage;
use App\Services\OTA\Flights\Domain\ValueObjects\BookingPolicy;
use App\Services\OTA\Flights\Domain\ValueObjects\FlightRemarks;

/**
 * =============================================================================
 * LegacySearchAdapter — آداپتور سازگاری با نسخه V1
 * =============================================================================
 *
 * هدف:
 *   این کلاس یک آداپتور یک‌طرفه است که خروجی SearchFlightResult (ساختار جدید
 *   V2 بر پایه DTOها و Entity‌ها) را به آرایه PHP‌ای تبدیل می‌کند که دقیقاً
 *   همان ساختار مورد انتظار BaseService::checkSearchFlightItem و بقیه کدهای
 *   قدیمی (V1) را دارد.
 *
 * چرا این آداپتور لازم است:
 *   کدهای قدیمی (Legacy) مستقیماً با آرایه‌های PHP کار می‌کنند و تغییر آن‌ها
 *   پرریسک است. این آداپتور لایه‌ای بین دو نسخه ایجاد می‌کند تا بدون لمس
 *   کدهای قدیمی، از ساختار جدید استفاده شود.
 *
 * ساختار خروجی نهایی هر flight item که BaseService انتظار دارد:
 * [
 *   'Service'            => string,
 *   'ServiceId'          => int,
 *   'ServiceBranch'      => int,
 *   'DisplayableService' => string,
 *   'Verified'           => bool,
 *   'FlightType'         => string,   // 'Charter' | 'WebService' | 'System'
 *   'FlightRoute'        => string,   // 'Internal' | 'International'
 *   'FlightNumber'       => string,
 *   'Origin'             => ['Iata' => string|array, 'Terminal' => bool],
 *   'Destination'        => ['Iata' => string|array, 'Terminal' => bool],
 *   'DepartureDateTime'  => string,
 *   'ArrivalDateTime'    => string|false,
 *   'Duration'           => int|false,
 *   'Aircraft'           => string|array,
 *   'Airline'            => string|array,  // BaseService می‌خواند: $item['Airline']['iata']
 *   'Remarks'            => [
 *       'AirlineSupplier'      => bool,
 *       'TourRequirement'      => bool,
 *       'OneWayRequirement'    => bool,
 *       'RoundtripRequirement' => bool,
 *       'PhoneRequirement'     => bool,
 *       'Description'          => string|false,
 *       'Special'              => bool,
 *       'Warranty'             => bool,
 *   ],
 *   'ReturningFlight'    => array|false,
 *   'Steps'              => array|false,
 *   'Classes'            => [   // آرایه‌ای از کلاس‌ها (checkSearchFlightItem روی این usort می‌کند)
 *       [
 *           'FlightStatus'      => bool,
 *           'Reservable'        => bool,
 *           'Status'            => string,
 *           'CancelationPolicy' => string|bool,
 *           'BookingPolicy'     => array|false,
 *           'Supplier'          => array,
 *           'SystemSupplier'    => array,
 *           'FlightId'          => string,
 *           'FareName'          => string|false,
 *           'CabinType'         => array,
 *           'AvailableSeat'     => int|false,
 *           'Rules'             => bool,
 *           'Financial'         => [    // آرایه flat (نه آبجکت)
 *               'PriceAdditions' => ['Citizens' => int],
 *               'CommissionPaid' => ['Percentage' => bool, 'Transaction' => string, 'MembershipRight' => bool],
 *               'Adult'   => ['BaseFare'=>int, 'Tax'=>int, 'Markup'=>int, 'TotalFare'=>int, 'Payable'=>int, 'Commission'=>['Percentage'=>float,'Final'=>int,'Price'=>int]],
 *               'Child'   => [...],
 *               'Infant'  => [...],
 *           ],
 *           'BaseData'          => [
 *               'Supplier'  => ['Supplier' => array, 'SystemSupplier' => array],
 *               'Financial' => [  // همان ساختار Financial بالا
 *                   'Adult' => [...], 'Child' => [...], 'Infant' => [...], ...
 *               ],
 *           ],
 *           'Baggage'           => [
 *               'Adult'  => ['Trunk'=>['Number'=>int|false,'TotalWeight'=>int|false], 'Hand'=>[...]],
 *               'Child'  => [...],
 *               'Infant' => [...],
 *           ],
 *           'Remarks'           => false | [   // checkSearchFlightItem به: $class['Remarks']['Inbound']['Special'] دسترسی دارد
 *               'Inbound' => [
 *                   'AirlineSupplier'      => bool,
 *                   'TourRequirement'      => bool,
 *                   'OneWayRequirement'    => bool,
 *                   'RoundtripRequirement' => bool,
 *                   'PhoneRequirement'     => bool,
 *                   'Description'          => string|false,
 *                   'Special'              => bool,
 *                   'Warranty'             => bool,
 *               ],
 *               'Outbound' => false|array,
 *           ],
 *       ],
 *   ],
 * ]
 */
class LegacySearchAdapter
{
    // =========================================================================
    // متد عمومی اصلی
    // =========================================================================

    /**
     * تبدیل SearchFlightResult به آرایه سازگار با V1
     *
     * این متد نقطه ورودی اصلی آداپتور است. ابتدا وضعیت موفقیت/خطا را بررسی
     * می‌کند و سپس هر پرواز را از طریق متد mapFlight به ساختار V1 نگاشت می‌کند.
     *
     * @param SearchFlightResult $result   شیء نتیجه جستجو از لایه Application
     * @param bool               $details  اگه true باشد، Iata به صورت آرایه کامل فرودگاه
     *                                     برگردانده می‌شود؛ اگه false باشد، فقط کد سه‌حرفی
     *                                     (مثل 'THR') برمی‌گردد.
     * @return array آرایه V1-compatible شامل کلیدهای 'Data' و 'Result'
     */
    public static function toArray(SearchFlightResult $result, bool $details = false): array
    {
        // خواندن داده‌های اصلی — هم حالت PascalCase (Data) و هم camelCase (data) را پشتیبانی می‌کند
        $data      = is_array($result->Data ?? null) ? $result->Data : (array) ($result->data ?? []);
        $rawResult = is_array($result->Result ?? null) ? $result->Result : (array) ($result->result ?? []);

        // ─── بررسی خطا ──────────────────────────────────────────────────────
        // اگر Status وجود نداشته باشد یا false باشد، پاسخ خطا برمی‌گردد.
        // کدهای قدیمی با وجود 'Status' => false شناسایی خطا می‌کنند.
        if (empty($data['Status']) || $data['Status'] === false) {
            return [
                'Data' => [
                    'Status'  => false,
                    'Time'    => $data['Time'] ?? time(),
                    // سازگاری با دو نام مختلف کلید خطا در منابع مختلف
                    'Code'    => $data['ErrorCode'] ?? $data['Code'] ?? '500',
                    'Message' => $data['ErrorMessage'] ?? $data['Message'] ?? 'خطایی رخ داده است',
                ],
                'Result' => $rawResult,
            ];
        }

        // ─── نگاشت پروازها ──────────────────────────────────────────────────
        // لیست پروازها را از دو کلید احتمالی می‌خواند ('Information' در V1 و 'flights' در V2)
        $flights     = $data['Information'] ?? $data['flights'] ?? [];
        $information = [];

        // هر شیء Flight را به آرایه V1 تبدیل می‌کند
        foreach ($flights as $flight) {
            $information[] = self::mapFlight($flight, $details);
        }

        return [
            'Data' => [
                'Status'       => true,
                'Time'         => $data['Time'] ?? time(),
                'CurrencyCode' => $data['CurrencyCode'] ?? 'IRR',
                'Information'  => $information,
            ],
            'Result' => $rawResult,
        ];
    }

    // =========================================================================
    // نگاشت پرواز (Flight)
    // =========================================================================

    /**
     * نگاشت یک شیء Flight به آرایه V1-compatible
     *
     * این متد ساختار اصلی هر پرواز را می‌سازد. نکات مهم:
     * - Origin و Destination بسته به $details، یا string سه‌حرفی یا آرایه کامل می‌شوند.
     * - FlightType و FlightRoute اگر BackedEnum باشند، مقدار string آن‌ها استخراج می‌شود.
     * - Steps اگر null باشد، false برمی‌گردد (نه آرایه خالی).
     *
     * @param Flight $flight  شیء پرواز از Domain
     * @param bool   $details حالت Iata (string یا آرایه کامل)
     * @return array آرایه V1-compatible پرواز
     */
    private static function mapFlight(Flight $flight, bool $details): array
    {
        // ─── تبدیل Origin و Destination به آرایه ────────────────────────────
        // هر دو ممکن است object یا array باشند؛ toArraySafe هر دو را handle می‌کند
        $originRaw      = self::toArraySafe($flight->origin);
        $destinationRaw = self::toArraySafe($flight->destination);

        // استخراج کد Iata با توجه به $details
        // اگر iata داخل آرایه باشد ['iata' => 'THR']، آن را می‌خواند؛ وگرنه خود مقدار را
        $originIata = self::resolveIata($originRaw['iata'] ?? $originRaw, $details);
        $destIata   = self::resolveIata($destinationRaw['iata'] ?? $destinationRaw, $details);

        // ─── نگاشت کلاس‌های پرواز ───────────────────────────────────────────
        // هر FlightClass entity به آرایه flat تبدیل می‌شود
        $classes = [];
        foreach ($flight->classes as $class) {
            $classes[] = self::mapClass($class, $details);
        }

        return [
            'Service'            => $flight->service,
            'ServiceId'          => $flight->serviceId,
            'ServiceBranch'      => $flight->serviceBranch,
            'DisplayableService' => $flight->displayableService,
            'Verified'           => $flight->verified,

            // اگر FlightType یک BackedEnum باشد (مثل enum FlightType: string)، مقدار string آن را می‌گیریم
            'FlightType'         => $flight->flightType instanceof \BackedEnum
                                        ? $flight->flightType->value
                                        : (string) $flight->flightType,

            // مشابه FlightType — مقدار string enum یا مستقیم
            'FlightRoute'        => $flight->flightRoute instanceof \BackedEnum
                                        ? $flight->flightRoute->value
                                        : (string) $flight->flightRoute,

            'FlightNumber'       => $flight->flightNumber,

            // Origin: Iata بسته به $details، string یا آرایه است
            'Origin'             => [
                'Iata'     => $originIata,
                'Terminal' => $originRaw['terminal'] ?? false,
            ],

            // Destination: مشابه Origin
            'Destination'        => [
                'Iata'     => $destIata,
                'Terminal' => $destinationRaw['terminal'] ?? false,
            ],

            'DepartureDateTime'  => $flight->departureDateTime,
            'ArrivalDateTime'    => $flight->arrivalDateTime,
            'Duration'           => $flight->duration,

            // Aircraft و Airline ممکن است object یا array باشند
            'Aircraft'           => self::toArraySafe($flight->aircraft),
            'Airline'            => self::toArraySafe($flight->airline),

            // Remarks در سطح پرواز (نه کلاس): BaseService به $item['Remarks']['TourRequirement'] و ... دسترسی دارد
            'Remarks'            => self::mapFlightRemarks($flight->remarks),

            'ReturningFlight'    => $flight->returningFlight,

            // Steps: اگر وجود داشت، هر Stopover به آرایه V1 تبدیل می‌شود؛ وگرنه false
            'Steps'              => $flight->steps
                                        ? array_map(fn($s) => self::mapStep($s), $flight->steps)
                                        : false,

            'Classes'            => $classes,
        ];
    }

    // =========================================================================
    // نگاشت کلاس پرواز (FlightClass)
    // =========================================================================

    /**
     * نگاشت یک شیء FlightClass به آرایه V1-compatible
     *
     * مهم‌ترین نکات این متد:
     * 1. Financial هم برای خود کلاس و هم برای BaseData باید flat array باشد (نه object).
     * 2. BaseData['Financial'] می‌تواند یک Financial object، آرایه V1، یا null باشد که
     *    هر سه حالت handle شده‌اند.
     * 3. Remarks در سطح کلاس ساختار متفاوتی دارد: شامل 'Inbound' و 'Outbound' است.
     *    BaseService به $class['Remarks']['Inbound']['Special'] و ... دسترسی دارد.
     *
     * @param FlightClass $class   شیء کلاس پرواز از Domain
     * @param bool        $details حالت Iata (بلا استفاده در این متد، برای سازگاری پاس می‌شود)
     * @return array آرایه V1-compatible کلاس پرواز
     */
    private static function mapClass(FlightClass $class, bool $details): array
    {
        // تبدیل Financial اصلی کلاس به آرایه V1
        $financial = self::mapFinancial($class->financial);

        // ─── تعیین Financial برای BaseData ──────────────────────────────────
        // BaseData['Financial'] می‌تواند سه حالت داشته باشد:
        $baseFinancialRaw = $class->baseData['Financial'] ?? null;

        if ($baseFinancialRaw instanceof Financial) {
            // حالت ۱: شیء Financial — مستقیم نگاشت می‌شود
            $baseFinancial = self::mapFinancial($baseFinancialRaw);
        } elseif (is_array($baseFinancialRaw) && isset($baseFinancialRaw['Adult'])) {
            // حالت ۲: آرایه V1 که ممکن است ناقص باشد (بدون PriceAdditions یا CommissionPaid)
            // ensureFinancialStructure کلیدهای احتمالاً غایب را با مقادیر پیش‌فرض پر می‌کند
            $baseFinancial = self::ensureFinancialStructure($baseFinancialRaw);
        } else {
            // حالت ۳: null یا ساختار ناشناخته — از Financial اصلی کلاس به عنوان fallback استفاده می‌شود
            $baseFinancial = $financial;
        }

        return [
            'FlightStatus'      => $class->flightStatus,
            'Reservable'        => $class->reservable,
            'Status'            => $class->status,
            'CancelationPolicy' => $class->cancelationPolicy,

            // BookingPolicy: اگر false باشد، false برمی‌گردد؛ وگرنه آرایه V1
            'BookingPolicy'     => self::mapBookingPolicy($class->bookingPolicy),

            // Supplier و SystemSupplier: object یا آرایه → آرایه V1
            'Supplier'          => self::toArraySafe($class->supplier),
            'SystemSupplier'    => self::toArraySafe($class->systemSupplier),

            'FlightId'          => $class->flightId,
            'FareName'          => $class->fareName,
            'CabinType'         => self::toArraySafe($class->cabinType),
            'AvailableSeat'     => $class->availableSeat,
            'Rules'             => $class->rules,

            // Financial اصلی کلاس به صورت flat array
            'Financial'         => $financial,

            // BaseData شامل اطلاعات تأمین‌کننده و Financial پایه (قبل از markup) است
            'BaseData'          => [
                'Supplier' => [
                    // اگر baseData['Supplier']['Supplier'] وجود نداشت، از supplier اصلی کلاس استفاده می‌شود
                    'Supplier'       => self::toArraySafe(
                        $class->baseData['Supplier']['Supplier'] ?? $class->supplier
                    ),
                    'SystemSupplier' => self::toArraySafe(
                        $class->baseData['Supplier']['SystemSupplier'] ?? $class->systemSupplier
                    ),
                ],
                'Financial' => $baseFinancial,
            ],

            // اطلاعات بار برای adult، child و infant
            'Baggage'           => self::mapBaggage($class->baggage),

            // Remarks سطح کلاس:
            // — اگر inboundRemarks نداشتیم: false (BaseService این حالت را handle می‌کند)
            // — اگر داشتیم: ['Inbound' => [...], 'Outbound' => false|array]
            'Remarks'           => self::mapClassRemarks($class->inboundRemarks, $class->outboundPolicy),
        ];
    }

    // =========================================================================
    // نگاشت Financial
    // =========================================================================

    /**
     * تبدیل شیء Financial به آرایه flat V1-compatible
     *
     * ساختار خروجی:
     * [
     *   'PriceAdditions' => ['Citizens' => int],
     *   'CommissionPaid' => ['Percentage' => bool, 'Transaction' => string, 'MembershipRight' => bool],
     *   'Adult'          => [...],  ← خروجی mapFarePrice
     *   'Child'          => [...],
     *   'Infant'         => [...],
     * ]
     *
     * @param Financial $financial شیء Financial از Domain
     * @return array آرایه V1-compatible
     */
    private static function mapFinancial(Financial $financial): array
    {
        return [
            // اضافه‌بهای شهروندی (مثلاً هزینه اضافه برای مسافران غیربومی)
            'PriceAdditions' => [
                'Citizens' => $financial->citizenPriceAddition ?? 0,
            ],
            // اطلاعات کمیسیون پرداخت‌شده به تأمین‌کننده
            'CommissionPaid' => [
                'Percentage'      => $financial->commissionPercentage ?? false,
                'Transaction'     => $financial->transaction ?? '0',
                'MembershipRight' => $financial->membershipRight ?? false,
            ],
            // قیمت برای هر نوع مسافر
            'Adult'   => self::mapFarePrice($financial->adult),
            'Child'   => self::mapFarePrice($financial->child),
            'Infant'  => self::mapFarePrice($financial->infant),
        ];
    }

    /**
     * تبدیل شیء FarePrice به آرایه V1-compatible
     *
     * ساختار خروجی:
     * [
     *   'BaseFare'   => int,   // نرخ پایه بدون مالیات و markup
     *   'Tax'        => int,   // مالیات
     *   'Markup'     => int,   // سود سرویس
     *   'TotalFare'  => int,   // BaseFare + Tax + Markup
     *   'Payable'    => int,   // مبلغ نهایی قابل پرداخت توسط مسافر
     *   'Commission' => ['Percentage' => float, 'Final' => int, 'Price' => int],
     * ]
     *
     * @param FarePrice $fare شیء قیمت از Domain
     * @return array آرایه V1-compatible
     */
    private static function mapFarePrice(FarePrice $fare): array
    {
        return [
            'BaseFare'  => $fare->baseFare,
            'Tax'       => $fare->tax,
            'Markup'    => $fare->markup,
            'TotalFare' => $fare->totalFare,
            'Payable'   => $fare->payable,
            'Commission' => [
                'Percentage' => $fare->commissionPercentage, // درصد کمیسیون
                'Final'      => $fare->commissionFinal,      // مبلغ نهایی کمیسیون
                'Price'      => $fare->commissionPrice,      // قیمت کمیسیون (قبل از تخفیف احتمالی)
            ],
        ];
    }

    /**
     * ساخت یک Financial خالی با مقادیر صفر/false
     *
     * در مواردی که Financial واقعی در دسترس نیست، این آرایه به عنوان
     * مقدار پیش‌فرض استفاده می‌شود تا ساختار V1 کامل باشد و خطای undefined key
     * ایجاد نشود.
     *
     * @return array آرایه Financial خالی
     */
    private static function emptyFinancial(): array
    {
        $emptyFare = [
            'BaseFare' => 0, 'Tax' => 0, 'Markup' => 0,
            'TotalFare' => 0, 'Payable' => 0,
            'Commission' => ['Percentage' => false, 'Final' => false, 'Price' => false],
        ];
        return [
            'PriceAdditions' => ['Citizens' => 0],
            'CommissionPaid' => ['Percentage' => false, 'Transaction' => '0', 'MembershipRight' => false],
            'Adult'   => $emptyFare,
            'Child'   => $emptyFare,
            'Infant'  => $emptyFare,
        ];
    }

    /**
     * تکمیل ساختار یک آرایه Financial که از V1 آمده اما ممکن است ناقص باشد
     *
     * برخی منابع قدیمی فقط 'Adult'، 'Child' و 'Infant' را ارسال می‌کنند و
     * 'PriceAdditions' یا 'CommissionPaid' را ندارند. این متد کلیدهای غایب را
     * با مقادیر پیش‌فرض ایمن جایگزین می‌کند.
     *
     * @param array $f آرایه Financial احتمالاً ناقص
     * @return array آرایه Financial کامل با ساختار V1
     */
    private static function ensureFinancialStructure(array $f): array
    {
        return [
            'PriceAdditions' => $f['PriceAdditions'] ?? ['Citizens' => 0],
            'CommissionPaid' => $f['CommissionPaid'] ?? [
                'Percentage' => false, 'Transaction' => '0', 'MembershipRight' => false
            ],
            // اگر Adult/Child/Infant وجود نداشت، با آرایه خالی پر می‌شود
            'Adult'   => $f['Adult']   ?? self::emptyFare(),
            'Child'   => $f['Child']   ?? self::emptyFare(),
            'Infant'  => $f['Infant']  ?? self::emptyFare(),
        ];
    }

    /**
     * ساخت یک FarePrice خالی با مقادیر صفر/false
     *
     * متد کمکی برای ensureFinancialStructure — وقتی داده قیمتی برای
     * یک نوع مسافر (Adult/Child/Infant) وجود ندارد، این ساختار استفاده می‌شود.
     *
     * @return array آرایه FarePrice خالی
     */
    private static function emptyFare(): array
    {
        return [
            'BaseFare' => 0, 'Tax' => 0, 'Markup' => 0,
            'TotalFare' => 0, 'Payable' => 0,
            'Commission' => ['Percentage' => false, 'Final' => false, 'Price' => false],
        ];
    }

    // =========================================================================
    // نگاشت Remarks
    // =========================================================================

    /**
     * نگاشت Remarks در سطح پرواز (Flight-level) به آرایه V1
     *
     * تفاوت با mapClassRemarks: این Remarks مستقیماً زیر $item قرار می‌گیرد،
     * نه داخل $item['Classes'][n]['Remarks']['Inbound'].
     * BaseService به این کلیدها دسترسی دارد:
     *   $item['Remarks']['TourRequirement']
     *   $item['Remarks']['Special']
     *   و ...
     *
     * @param FlightRemarks $remarks شیء Remarks پرواز
     * @return array آرایه V1-compatible Remarks
     */
    private static function mapFlightRemarks(FlightRemarks $remarks): array
    {
        return [
            'AirlineSupplier'      => $remarks->airlineSupplier,       // آیا ایرلاین مستقیماً تأمین‌کننده است؟
            'TourRequirement'      => $remarks->tourRequirement,        // نیاز به ثبت تور دارد؟
            'OneWayRequirement'    => $remarks->oneWayRequirement,      // فقط یک‌طرفه قابل رزرو است؟
            'RoundtripRequirement' => $remarks->roundtripRequirement,   // فقط رفت‌وبرگشتی قابل رزرو است؟
            'PhoneRequirement'     => $remarks->phoneRequirement,       // نیاز به تماس تلفنی برای رزرو دارد؟
            'Description'          => $remarks->description,            // توضیحات آزاد (string|false)
            'Special'              => $remarks->special,                // پرواز ویژه است؟
            'Warranty'             => $remarks->warranty,               // ضمانت دارد؟
        ];
    }

    /**
     * نگاشت Remarks در سطح کلاس پرواز (Class-level) به آرایه V1
     *
     * این Remarks ساختار متفاوتی دارد: شامل 'Inbound' (اطلاعات رفت) و
     * 'Outbound' (سیاست برگشت) است.
     *
     * قوانین دسترسی در BaseService:
     *   $class['Remarks']['Inbound']['Special']
     *   $class['Remarks']['Inbound']['TourRequirement']
     *   $class['Remarks']['Outbound']['TourRequirement']
     *
     * اگر $inbound === false باشد، false برمی‌گردد (نه آرایه خالی).
     * BaseService این حالت را با if($class['Remarks']) بررسی می‌کند.
     *
     * @param FlightRemarks|false $inbound        Remarks پرواز رفت، یا false اگه وجود ندارد
     * @param BookingPolicy|false $outboundPolicy  سیاست پرواز برگشت، یا false
     * @return array|false آرایه V1-compatible یا false
     */
    private static function mapClassRemarks(
        FlightRemarks|false $inbound,
        BookingPolicy|false $outboundPolicy
    ): array|false {
        // اگر اطلاعات Inbound وجود ندارد، false برمی‌گردد — نه آرایه خالی
        if ($inbound === false) {
            return false;
        }

        return [
            // Inbound: Remarks مربوط به پرواز رفت
            'Inbound' => [
                'AirlineSupplier'      => $inbound->airlineSupplier,
                'TourRequirement'      => $inbound->tourRequirement,
                'OneWayRequirement'    => $inbound->oneWayRequirement,
                'RoundtripRequirement' => $inbound->roundtripRequirement,
                'PhoneRequirement'     => $inbound->phoneRequirement,
                'Description'          => $inbound->description,
                'Special'              => $inbound->special,
                'Warranty'             => $inbound->warranty,
            ],
            // Outbound: اگر BookingPolicy برای پرواز برگشت وجود داشت، نگاشت می‌شود؛ وگرنه false
            'Outbound' => $outboundPolicy
                ? self::mapOutboundPolicy($outboundPolicy)
                : false,
        ];
    }

    /**
     * نگاشت BookingPolicy پرواز برگشت (Outbound) به آرایه V1
     *
     * این ساختار تفاوت‌هایی با mapBookingPolicy دارد — کلیدها به نام‌های
     * متفاوتی در V1 نگاشت می‌شوند که Legacy برای نمایش استفاده می‌کند.
     *
     * @param BookingPolicy $policy شیء سیاست رزرو پرواز برگشت
     * @return array آرایه V1-compatible
     */
    private static function mapOutboundPolicy(BookingPolicy $policy): array
    {
        return [
            // پروازهای برگشتی مجاز (لیست سفید)
            'AllowedReturnFlights'                 => $policy->returningFlightMustEqualList,
            // پروازهای برگشتی غیرمجاز (لیست سیاه)
            'UnauthorizedReturnFlights'            => $policy->returningFlightMustNotEqualList,
            // آیا برگشت باید با همان ایرلاین رفت باشد؟
            'ReturnOnlyFromTheAirlineOfOrigin'     => $policy->restrictedReturningBySameAirline,
            // شناسه تأمین‌کننده پرواز برگشت (اگر محدودیت دارد)
            'ReturnFlightProvider'                 => $policy->returnFlightSupplierId,
            // حداقل و حداکثر فاصله زمانی بین رفت و برگشت (به روز)
            'DistanceToReturnFlight'               => [
                'Min' => $policy->fareMinStayDays,
                'Max' => $policy->fareMaxStayDays,
            ],
        ];
    }

    // =========================================================================
    // نگاشت BookingPolicy
    // =========================================================================

    /**
     * نگاشت شیء BookingPolicy به آرایه V1-compatible
     *
     * اگر BookingPolicy وجود نداشت (false)، false برمی‌گردد.
     * FareMinStay و FareMaxStay فقط اگر مقدار داشتند به آرایه تبدیل می‌شوند؛
     * وگرنه false برمی‌گردند.
     *
     * @param BookingPolicy|false $policy شیء BookingPolicy یا false
     * @return array|false آرایه V1-compatible یا false
     */
    private static function mapBookingPolicy(BookingPolicy|false $policy): array|false
    {
        if ($policy === false) return false;

        return [
            // آیا این بلیت برای استفاده در تور محدود است؟
            'RestrictedForTour'                      => $policy->restrictedForTour,
            // آیا پرواز برگشت نمی‌تواند با هیچ پرواز دیگری برابر باشد؟
            'ReturningFlightMustNotEqualToAnyFlight' => $policy->returningFlightMustNotEqualToAnyFlight,
            // آیا پرواز برگشت باید با یکی از پروازهای موجود برابر باشد؟
            'ReturningFlightMustEqualToAnyFlight'    => $policy->returningFlightMustEqualToAnyFlight,
            // آیا پرواز برگشت باید همان ایرلاین رفت باشد؟
            'RestrictedReturningBySameAirline'       => $policy->restrictedReturningBySameAirline,
            // لیست پروازهایی که پرواز برگشت باید از بین آن‌ها باشد
            'ReturningFlightMustEqualList'           => $policy->returningFlightMustEqualList,
            // لیست پروازهایی که پرواز برگشت نباید از بین آن‌ها باشد
            'ReturningFlightMustNotEqualList'        => $policy->returningFlightMustNotEqualList,
            // حداقل مدت اقامت (به روز) — اگر null باشد: false
            'FareMinStay'                            => $policy->fareMinStayDays
                ? ['MinimumStayDay' => $policy->fareMinStayDays] : false,
            // حداکثر مدت اقامت (به روز) — اگر null باشد: false
            'FareMaxStay'                            => $policy->fareMaxStayDays
                ? ['MaximumStayDay' => $policy->fareMaxStayDays] : false,
        ];
    }

    // =========================================================================
    // نگاشت Baggage
    // =========================================================================

    /**
     * نگاشت شیء Baggage به آرایه V1-compatible
     *
     * برای هر نوع مسافر (Adult/Child/Infant)، اطلاعات چمدان (Trunk = بار اصلی)
     * و دستی (Hand = بار کابین) به صورت جداگانه ارائه می‌شود.
     * مقادیر Number و TotalWeight ممکن است false/null باشند (وقتی اطلاعات موجود نیست).
     *
     * @param Baggage $baggage شیء Baggage از Domain
     * @return array آرایه V1-compatible با ساختار Adult/Child/Infant > Trunk|Hand > Number|TotalWeight
     */
    private static function mapBaggage(Baggage $baggage): array
    {
        return [
            'Adult' => [
                'Trunk' => [
                    'Number'      => $baggage->adult->trunkNumber,  // تعداد چمدان بار اصلی
                    'TotalWeight' => $baggage->adult->trunkWeight,  // وزن کل بار اصلی (کیلوگرم)
                ],
                'Hand' => [
                    'Number'      => $baggage->adult->handNumber,   // تعداد کیف دستی
                    'TotalWeight' => $baggage->adult->handWeight,   // وزن کل بار دستی (کیلوگرم)
                ],
            ],
            'Child' => [
                'Trunk' => [
                    'Number'      => $baggage->child->trunkNumber,
                    'TotalWeight' => $baggage->child->trunkWeight,
                ],
                'Hand' => [
                    'Number'      => $baggage->child->handNumber,
                    'TotalWeight' => $baggage->child->handWeight,
                ],
            ],
            'Infant' => [
                'Trunk' => [
                    'Number'      => $baggage->infant->trunkNumber,
                    'TotalWeight' => $baggage->infant->trunkWeight,
                ],
                'Hand' => [
                    'Number'      => $baggage->infant->handNumber,
                    'TotalWeight' => $baggage->infant->handWeight,
                ],
            ],
        ];
    }

    // =========================================================================
    // نگاشت Steps (توقفگاه‌ها)
    // =========================================================================

    /**
     * نگاشت یک توقف میانی (Stopover) به آرایه V1-compatible
     *
     * هر Stop در یک پرواز غیرمستقیم اطلاعات فرودگاه توقف، زمان رسیدن و
     * حرکت و مدت توقف را دارد.
     *
     * نکته: StopoverAirport و TimeFromStartToStop و StopTime هر سه از
     * یک منبع می‌آیند — V1 آن‌ها را جداگانه ذخیره می‌کرد.
     *
     * @param \App\Services\OTA\Flights\Domain\ValueObjects\Stopover $step شیء توقف میانی
     * @return array آرایه V1-compatible توقف میانی
     */
    private static function mapStep(\App\Services\OTA\Flights\Domain\ValueObjects\Stopover $step): array
    {
        return [
            'StopoverAirport'     => $step->airportIata,            // کد Iata فرودگاه توقف
            'TimeFromStartToStop' => $step->stopDurationMinutes,    // زمان از مبدأ تا این توقف (دقیقه)
            'StopTime'            => $step->stopDurationMinutes,    // مدت توقف (دقیقه) — در V1 هر دو ذخیره می‌شوند
            'ArrivalDateTime'     => $step->arrivalDateTime,        // زمان رسیدن به فرودگاه توقف
            'DepartureDateTime'   => $step->departureDateTime,      // زمان حرکت از فرودگاه توقف
        ];
    }

    // =========================================================================
    // تبدیل Iata
    // =========================================================================

    /**
     * تبدیل مقدار Iata به فرمت مناسب بر اساس حالت $details
     *
     * دو حالت متفاوت در BaseService وجود دارد:
     *
     * حالت details=false (جستجوی ساده):
     *   BaseService خط ۲۶۳: if ($item['Origin']['Iata'] == $data['OriginIataCode'])
     *   → باید مستقیماً string سه‌حرفی باشد تا مقایسه == کار کند
     *
     * حالت details=true (نمایش کامل):
     *   BaseService خط ۵۰۱۳: $item['Origin']['Iata']['iata'] ?? $item['Origin']['Iata']
     *   → هر دو حالت string و آرایه handle شده‌اند
     *
     * @param mixed $iata   مقدار Iata (string یا آرایه ['iata' => 'THR', ...])
     * @param bool  $details حالت خروجی
     * @return mixed string سه‌حرفی اگه details=false، آرایه کامل اگه details=true
     */
    private static function resolveIata(mixed $iata, bool $details): mixed
    {
        if (!$details) {
            // خروجی string مستقیم برای مقایسه در BaseService
            if (is_string($iata)) return $iata;
            if (is_array($iata)) return $iata['iata'] ?? $iata;  // کد سه‌حرفی را از آرایه استخراج می‌کند
            return $iata;
        }

        // خروجی آرایه کامل اطلاعات فرودگاه
        // اگر قبلاً آرایه بود، همان را برمی‌گرداند؛ وگرنه آرایه ['iata' => $iata] می‌سازد
        return is_array($iata) ? $iata : ['iata' => $iata];
    }

    // =========================================================================
    // متدهای کمکی (Helpers)
    // =========================================================================

    /**
     * تبدیل ایمن هر مقداری به آرایه PHP
     *
     * این متد سه نوع ورودی را handle می‌کند:
     * 1. Object با متد toArray(): آن را فراخوانی می‌کند
     * 2. Object بدون toArray(): از JSON encode/decode برای تبدیل استفاده می‌کند
     * 3. آرایه: بدون تغییر برمی‌گرداند
     * 4. null یا سایر انواع: آرایه خالی برمی‌گرداند
     *
     * این الگو وقتی Domain objects ممکن است یا آرایه باشند یا object استفاده می‌شود
     * تا کدهای Legacy که فقط با آرایه کار می‌کنند مشکل نداشته باشند.
     *
     * @param mixed $data داده ورودی (هر نوع)
     * @return array آرایه PHP
     */
    private static function toArraySafe(mixed $data): array
    {
        if (is_object($data)) {
            // اگر object متد toArray() دارد، از آن استفاده می‌کنیم (بهترین حالت)
            if (method_exists($data, 'toArray')) return $data->toArray();
            // وگرنه از JSON encode/decode استفاده می‌کنیم (fallback عمومی)
            return json_decode(json_encode($data), true) ?? [];
        }
        return is_array($data) ? $data : [];
    }
}