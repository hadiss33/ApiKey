<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Legency;

use App\Jobs\TemporaryReservation;
use App\Lib\Auxiliary\Visa;
use App\Services\OTA\Flights\Application\Contracts\FlightProviderInterface;
use App\Services\OTA\Flights\Application\DTOs\ActiveRoutesResult;
use App\Services\OTA\Flights\Application\DTOs\BalanceResult;
use App\Services\OTA\Flights\Application\DTOs\BookFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\BookFlightResult;
use App\Services\OTA\Flights\Application\DTOs\BookStatusRequest;
use App\Services\OTA\Flights\Application\DTOs\BookStatusResult;
use App\Services\OTA\Flights\Application\DTOs\LockFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\LockFlightResult;
use App\Services\OTA\Flights\Application\DTOs\SearchFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\SearchFlightResult;
use App\Services\OTA\Flights\Domain\Exceptions\CredentialNotFoundException;
use App\Services\OTA\Flights\Domain\Exceptions\ProviderException;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Auth\SepehrCredential;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Config\SepehrConfig;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Http\SepehrHttpClient;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Mapper\SepehrFlightMapper;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Repositories\SepehrActiveRouteRepository;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Repositories\SepehrCredentialRepository;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Repositories\AirportRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Provider قدیمی (Legacy) سپهر
 *
 * این کلاس پیاده‌سازی کامل چرخه رزرو پرواز سپهر را بر عهده دارد:
 * - جستجوی پرواز
 * - قفل کردن ظرفیت (Lock)
 * - ثبت رزرو (Book)
 * - بررسی وضعیت رزرو (BookStatus)
 * - همگام‌سازی مسیرهای فعال
 * - دریافت اعتبار حساب
 *
 * در صورت نبود Credential شعبه، امکان استفاده از Hub Provider
 * به عنوان مسیر جایگزین وجود دارد.
 */
class SepehrFlightLegency implements FlightProviderInterface
{
    /**
     * @var bool $isHub مشخص می‌کند آیا برای این درخواست از Hub (مسیر جایگزین) استفاده شده است یا خیر.
     */
    private bool $isHub = false;

    /**
     * تزریق وابستگی‌های (Dependency Injection) مورد نیاز کلاس
     *
     * @param SepehrHttpClient $httpClient کلاینت اختصاصی برای ارسال درخواست‌های HTTP به سپهر
     * @param SepehrCredentialRepository $credentialRepo ریپازیتوری اطلاعات احراز هویت (Credentials)
     * @param SepehrActiveRouteRepository $activeRouteRepo ریپازیتوری بررسی مسیرهای فعال پروازی
     * @param SepehrFlightMapper $flightMapper کلاس مبدل (Mapper) برای استانداردسازی پاسخ‌های سپهر
     * @param AirportRepository $airportRepo ریپازیتوری اطلاعات فرودگاه‌ها (برای تبدیل IATA به شناسه)
     */
    public function __construct(
        private readonly SepehrHttpClient            $httpClient,
        private readonly SepehrCredentialRepository  $credentialRepo,
        private readonly SepehrActiveRouteRepository $activeRouteRepo,
        private readonly SepehrFlightMapper          $flightMapper,
        private readonly AirportRepository           $airportRepo,
    ) {}

    // ─── Search ──────────────────────────────────────────────────────────────

    /**
     * جستجوی پرواز در تمامی تامین‌کنندگان فعال سپهر
     *
     * روند اجرا:
     * 1- دریافت Credentialهای مجاز شعبه
     * 2- بررسی فعال بودن مسیر در ActiveRoute
     * 3- ارسال درخواست Search به هر تامین‌کننده
     * 4- تجمیع نتایج موفق و ناموفق
     * 5- تبدیل خروجی خام به ساختار استاندارد سیستم
     *
     * نکته: اگر حداقل یک تامین‌کننده پاسخ موفق داشته باشد، خطاهای سایر تامین‌کنندگان باعث شکست کل عملیات نخواهند شد.
     *
     * @param SearchFlightRequest $request آبجکت حاوی پارامترهای جستجو (مبدا، مقصد، تاریخ و ...)
     * @return SearchFlightResult نتیجه تجمیع‌شده و استاندارد جستجو
     */
    public function search(SearchFlightRequest $request): SearchFlightResult
    {
        // 1. دریافت توکن‌ها و اطلاعات احراز هویت مرتبط با شعبه یا تامین‌کنندگان درخواستی
        try {
            $credentials = $this->resolveCredentials($request->branch, $request->supplierIds);
        } catch (CredentialNotFoundException $e) {
            Log::warning('SepehrFlightLegency::search - credential not found', [
                'branch'  => $request->branch,
                'message' => $e->getMessage(),
            ]);
            return new SearchFlightResult(
                Data: [
                    'Status'       => false,
                    'Time'         => time(),
                    'Code'         => $e->getProviderCode(),
                    'Message'      => $e->getMessage(),
                ],
                Result: [],
            );
        }

        // تبدیل کدهای یاتا به شناسه‌های دیتابیسی فرودگاه‌ها برای بررسی در مسیرهای فعال
        $originId      = $this->airportRepo->getAirportId($request->originIata);
        $destinationId = $this->airportRepo->getAirportId($request->destinationIata);
        $dayOfWeek     = strtolower(Carbon::parse($request->departureDate)->englishDayOfWeek);

        $apiResults = [];

        // حلقه روی تمام تامین‌کنندگان (Credentials) یافت شده
        foreach ($credentials as $credential) {
            // 2. برای جلوگیری از فراخوانی غیرضروری وب‌سرویس، ابتدا
            // بررسی می‌شود که مسیر موردنظر در جدول ActiveRoute فعال باشد.
            $route = $this->activeRouteRepo->findRoute(
                $credential->supplierObjectId,
                $originId,
                $destinationId,
                $dayOfWeek,
            );

            // اگر مسیر برای این تامین‌کننده در این روز فعال نیست، از آن عبور می‌کنیم
            if (is_null($route)) continue;

            $params = [
                'OriginIataCode' => $request->originIata,
                'DestinationIataCode' => $request->destinationIata,
                'DepartureDate' => $request->departureDate,
                'FetchSupplierWebserviceFlights' => true,
                'FetchFlighsWithBookingPolicy' => true,
                'Language' => 'FA',
            ];

            // 3. ارسال درخواست Search به وب‌سرویس تامین‌کننده
            try {
                $raw = $this->httpClient->post($credential, 'SearchByRouteAndDate', $params);

                // بررسی وجود پیام خطا در پاسخ خام دریافتی
                if (isset($raw['ErrorMessage'])) {
                    Log::warning('SepehrFlightLegency::search - provider error', [
                        'supplier' => $credential->supplierObjectId,
                        'message'  => $raw['ErrorMessage'],
                    ]);
                    Visa::addSystemReport([
                        'supplier' => $credential->supplierObjectId,
                        'Message'  => $raw['ErrorMessage'],
                        'Trace'    => $raw['ExceptionType'] ?? '',
                    ]);
                    $apiResults[] = $this->buildErrorResult($credential, $raw['ErrorMessage']);
                    continue;
                }

                // ثبت موفقیت‌آمیز نتیجه جستجو برای این تامین‌کننده
                $apiResults[] = [
                    'status'            => true,
                    'serviceId'         => $credential->id,
                    'serviceBranch'     => $credential->branch,
                    'isHub'             => $credential->isHub,
                    'supplier'          => $credential->supplierObjectId,
                    'CurrencyCode'      => 'IRR',
                    'CharterFlights'    => $this->tagFlights($raw['CharterFlights']    ?? [], $credential),
                    'WebserviceFlights' => $this->tagFlights($raw['WebserviceFlights'] ?? [], $credential),
                ];
            } catch (ProviderException $e) {
                // خطاهای سطح HTTP یا خطاهای پیش‌بینی نشده تامین‌کننده
                Log::error('SepehrFlightLegency::search - http error', [
                    'supplier' => $credential->supplierObjectId,
                    'code'     => $e->getProviderCode(),
                    'message'  => $e->getMessage(),
                ]);
                $apiResults[] = $this->buildErrorResult($credential, $e->getMessage());
            }
        }

        // اگر هیچ مسیر فعالی در دیتابیس برای این مبدا/مقصد پیدا نشد
        if (empty($apiResults)) {
            return new SearchFlightResult(
                Data: [
                    'Status'  => false,
                    'Time'    => time(),
                    'Code'    => '1503',
                    'Message' => 'No active routes found',
                ],
                Result: [],
            );
        }

        // بررسی اینکه آیا همه تامین‌کنندگان دارای وضعیت خطا هستند یا خیر
        $hasSuccess = collect($apiResults)->contains('status', true);
        if (! $hasSuccess) {
            return new SearchFlightResult(
                Data: [
                    'Status'  => false,
                    'Time'    => time(),
                    'Code'    => '1503',
                    'Message' => 'All providers returned error',
                ],
                Result: $apiResults,
            );
        }

        // 5. مپ کردن و تبدیل داده‌های خام تمامی تامین‌کنندگان به فرمت استاندارد بیزینس
        try {
            $flights = $this->flightMapper->mapSearchResponse(
                $apiResults,
                $request->withDetails,
                $request->branch,
            );
        } catch (Throwable $e) {
            Log::error('SepehrFlightLegency::search - mapping error', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            return new SearchFlightResult(
                Data: [
                    'Status'  => false,
                    'Time'    => time(),
                    'Code'    => '500',
                    'Message' => 'خطا در پردازش نتایج: ' . $e->getMessage(),
                ],
                Result: $apiResults,
            );
        } catch (Exception $e) {
            Log::error('SepehrFlightLegency::search - mapping error', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            return new SearchFlightResult(
                Data: [
                    'Status'  => false,
                    'Time'    => time(),
                    'Code'    => '500',
                    'Message' => 'خطا در پردازش نتایج: ' . $e->getMessage(),
                ],
                Result: $apiResults,
            );
        }

        // بازگرداندن نتایج نهایی به همراه لیست پروازهای استاندارد شده
        return new SearchFlightResult(
            Data: [
                'Status'       => true,
                'Time'         => time(),
                'CurrencyCode' => 'IRR',
                'Information'  => $flights,
            ],
            Result: $apiResults,
        );
    }


    // ─── Lock ────────────────────────────────────────────────────────────────

    /**
     * رزرو موقت ظرفیت پرواز (Lock)
     *
     * این متد ظرفیت مورد نظر را برای مدت زمان کوتاهی قفل می‌کند.
     * پس از موفقیت، LockId برگشت داده می‌شود که برای عملیات Book (نهایی‌سازی) مورد نیاز است.
     *
     * @param LockFlightRequest $request اطلاعات مربوط به پرواز و مسافران جهت قفل کردن ظرفیت
     * @return LockFlightResult وضعیت قفل شدن پرواز به همراه شناسه قفل (LockId)
     */
    public function lock(LockFlightRequest $request): LockFlightResult
    {
        // یافتن تامین‌کننده مشخص برای انجام عملیات Lock
        $credential = $this->credentialRepo->getBySupplier($request->supplierId);

        if (! $credential) {
            throw CredentialNotFoundException::forBranch($request->branch);
        }

        try {
            $raw = $this->httpClient->post($credential, 'Lock', $request->lockData);

            // در صورتی که خطایی از سمت سرویس در پاسخ Lock بازگردد
            if (isset($raw['ErrorMessage'])) {
                return new LockFlightResult(
                    status: false,
                    lockId: false,
                    rawResult: $raw,
                    errorCode: '1502-' . ($raw['ExceptionType'] ?? 'Exception'),
                    errorMessage: $raw['ErrorMessage'],
                );
            }

            // Lock موفقیت‌آمیز بوده و شناسه DepartureSegmentLockId دریافت شده است
            if (isset($raw['DepartureSegmentLockId'])) {
                return new LockFlightResult(
                    status: true,
                    lockId: (string) $raw['DepartureSegmentLockId'],
                    rawResult: $raw,
                );
            }

            // ساختار پاسخ نامعتبر است
            return new LockFlightResult(
                status: false,
                lockId: false,
                rawResult: $raw,
                errorCode: '1502',
                errorMessage: 'پاسخ ناشناخته از سپهر دریافت شد.',
            );
        } catch (ProviderException $e) {
            return new LockFlightResult(
                status: false,
                lockId: false,
                rawResult: [],
                errorCode: $e->getProviderCode() ?: ('2001-' . $e->getCode()),
                errorMessage: $e->getMessage(),
            );
        }
    }


    // ─── Book ────────────────────────────────────────────────────────────────

    /**
     * ثبت نهایی رزرو (Book)
     *
     * به دلیل زمان‌بر بودن عملیات Book در سپهر، درخواست با Timeout طولانی‌تر ارسال می‌شود.
     * در صورت فعال بودن SubData اطلاعات رزرو برای بازیابی و مانیتورینگ در Queue (صف snailJob) ذخیره می‌شود.
     *
     * @param BookFlightRequest $request اطلاعات کامل رزرو (مسافران، LockId و ...)
     * @return BookFlightResult نتیجه نهایی عملیات رزرو شامل PNR یا خطای مربوطه
     */
    public function book(BookFlightRequest $request): BookFlightResult
    {
        $credential = $this->credentialRepo->getBySupplier($request->supplierId);

        if (! $credential) {
            throw CredentialNotFoundException::forBranch($request->branch);
        }

        // ارسال داده‌های مربوطه به صف جهت لاگ‌گیری و پیگیری‌های احتمالی در صورت تایم‌اوت شدن فرآیند
        if ($request->subData) {
            $url    = $credential->url . SepehrConfig::getEndpoint('Book');
            $params = array_merge($credential->buildParams('Book'), $request->bookingData);

            TemporaryReservation::dispatch([
                'id' => $request->subData['lockId'],
                'key' => 'url',
                'value' => $url,
            ])->delay(now()->addMinutes(10))->onQueue('snailJob');

            TemporaryReservation::dispatch([
                'id' => $request->subData['lockId'],
                'key' => 'reservation_request',
                'value' => $params,
            ])->delay(now()->addMinutes(10))->onQueue('snailJob');
        }

        try {
            // استفاده از postWithTimeout به دلیل تاخیرهای احتمالی در صدور بلیت سپهر
            $raw = $this->httpClient->postWithTimeout($credential, 'Book', $request->bookingData);
            
            // ذخیره اطلاعات درخواست رزرو (پاسخ دریافتی) برای پیگیری‌های بعدی در صف
            if ($request->subData) {
                TemporaryReservation::dispatch([
                    'id' => $request->subData['lockId'],
                    'key' => 'reservation',
                    'value' => $raw,
                ])->delay(now()->addMinutes(10))->onQueue('snailJob');
            }

            // بررسی عدم وجود PNR و وجود خطای صریح در بدنه پاسخ
            if (! isset($raw['LocalPnr']) && isset($raw['ErrorMessage'])) {
                return new BookFlightResult(
                    status: false,
                    booking: false,
                    rawResult: $raw,
                    errorCode: '1502-' . ($raw['ExceptionType'] ?? ''),
                    errorMessage: $raw['ErrorMessage'],
                );
            }

            // تبدیل اطلاعات رزرو با استفاده از Mapper
            $booking = $this->flightMapper->mapBookingResponse($raw, $request->subData ?? []);

            return new BookFlightResult(status: true, booking: $booking, rawResult: $raw);
            
        } catch (ProviderException $e) {
            /**
             * مدیریت خطاهای Book
             *
             * در برخی موارد سپهر رزرو را انجام می‌دهد اما پاسخ Book به دلیل Timeout یا اختلال شبکه به سیستم باز نمی‌گردد.
             * برای جلوگیری از ثبت رزرو نامشخص (و جلوگیری از ضرر مالی)، وضعیت رزرو مجدداً از طریق BookGetStatus استعلام می‌شود.
             */
            return $this->handleBookFailure($credential, $request, $e);
        }
    }

    // ─── BookStatus ──────────────────────────────────────────────────────────

    /**
     * استعلام وضعیت یک رزرو ثبت شده (BookGetStatus)
     *
     * برای بررسی موفقیت، ابطال یا در حال انجام بودن یک PNR محلی از این متد استفاده می‌شود.
     *
     * @param BookStatusRequest $request حاوی LocalInventoryPnr برای استعلام
     * @return BookStatusResult نتیجه و وضعیت فعلی رزرو در سیستم سپهر
     */
    public function getBookStatus(BookStatusRequest $request): BookStatusResult
    {
        $credential = $this->credentialRepo->getBySupplier($request->supplierId);

        if (! $credential) {
            throw CredentialNotFoundException::forBranch($request->branch);
        }

        try {
            $raw = $this->httpClient->postWithTimeout($credential, 'BookGetStatus', [
                'YourLocalInventoryPnr' => $request->localInventoryPnr,
            ]);

            // وجود خطا در پاسخ وب‌سرویس
            if (isset($raw['ErrorMessage'])) {
                return new BookStatusResult(
                    status: false,
                    statusId: false,
                    statusDesc: false,
                    localPnr: false,
                    failReason: false,
                    rawResult: $raw,
                    errorCode: '1504-' . ($raw['ExceptionType'] ?? 'Exception'),
                    errorMessage: $raw['ErrorMessage'],
                );
            }

            // بررسی StatusId؛ مقدار 1 در سپهر نشان‌دهنده موفقیت کامل است
            if (isset($raw['StatusId']) && (int) $raw['StatusId'] !== 1) {
                $failReason = $raw['FailReason'] ?? false;
                return new BookStatusResult(
                    status: false,
                    statusId: (int) $raw['StatusId'],
                    statusDesc: $raw['StatusDesc']  ?? false,
                    localPnr: $raw['LocalPnr']    ?? false,
                    failReason: $failReason,
                    rawResult: $raw,
                    errorCode: '1505-' . $raw['StatusId'],
                    errorMessage: $request->localInventoryPnr
                        . ':' . ($raw['StatusDesc'] ?? '')
                        . ($failReason ? ' | ' . $failReason : ''),
                );
            }

            // رزرو در سیستم سپهر تایید (Confirmed) شده است
            if (isset($raw['StatusId']) && (int) $raw['StatusId'] === 1) {
                return new BookStatusResult(
                    status: true,
                    statusId: 1,
                    statusDesc: $raw['StatusDesc'] ?? false,
                    localPnr: $raw['LocalPnr']   ?? false,
                    failReason: false,
                    rawResult: $raw,
                );
            }

            // در صورتی که ساختار پاسخ پیش‌بینی نشده باشد
            return new BookStatusResult(
                status: false,
                statusId: false,
                statusDesc: false,
                localPnr: false,
                failReason: false,
                rawResult: $raw,
                errorCode: '1504',
                errorMessage: 'پاسخ ناشناخته از سپهر دریافت شد.',
            );
        } catch (ProviderException $e) {
            return new BookStatusResult(
                status: false,
                statusId: false,
                statusDesc: false,
                localPnr: false,
                failReason: false,
                rawResult: [],
                errorCode: $e->getProviderCode() ?: ('2002-' . $e->getCode()),
                errorMessage: $e->getMessage(),
            );
        }
    }

    // ─── Book ────────────────────────────────────────────────────────────────────

    public function book(BookFlightRequest $request): BookFlightResult
    {
        $credential = $this->credentialRepo->getBySupplier($request->supplierId);
        if (! $credential) {
            throw CredentialNotFoundException::forBranch($request->branch);
        }

        // Dispatch TemporaryReservation jobs قبل از Book
        if ($request->subData) {
            $url = $credential->url . SepehrConfig::getEndpoint('Book');
            $params = array_merge($credential->buildParams('Book'), $request->bookingData);

            TemporaryReservation::dispatch([
                'id' => $request->subData['lockId'],
                'key' => 'url',
                'value' => $url,
            ])->delay(now()->addMinutes(10))->onQueue('snailJob');

            TemporaryReservation::dispatch([
                'id' => $request->subData['lockId'],
                'key' => 'reservation_request',
                'value' => $params,
            ])->delay(now()->addMinutes(10))->onQueue('snailJob');
        }

        try {
            $raw = $this->httpClient->postWithTimeout($credential, 'Book', $request->bookingData);

            if ($request->subData) {
                TemporaryReservation::dispatch([
                    'id' => $request->subData['lockId'],
                    'key' => 'reservation',
                    'value' => $raw,
                ])->delay(now()->addMinutes(10))->onQueue('snailJob');
            }

            if (! isset($raw['LocalPnr']) && isset($raw['ErrorMessage'])) {
                return new BookFlightResult(
                    status: false,
                    booking: false,
                    rawResult: $raw,
                    errorCode: '1502-' . ($raw['ExceptionType'] ?? ''),
                    errorMessage: $raw['ErrorMessage'],
                );
            }

            $booking = $this->flightMapper->mapBookingResponse($raw, $request->subData ?? []);

            return new BookFlightResult(status: true, booking: $booking, rawResult: $raw);
        } catch (ProviderException $e) {
            // fallback: BookGetStatus
            return $this->handleBookFailure($credential, $request, $e);
        }
    }

    // ─── Balance ─────────────────────────────────────────────────────────────────

    /**
     * دریافت موجودی اعتبار پنل (CurrentBalance)
     *
     * @param int $supplierId شناسه تامین‌کننده مورد نظر در سیستم
     * @return BalanceResult میزان موجودی دریافت شده و اطلاعات تکمیلی آن
     */
    public function getBalance(int $supplierId): BalanceResult
    {
        $credential = $this->credentialRepo->getBySupplier($supplierId);

        if (! $credential) {
            throw CredentialNotFoundException::forBranch($supplierId);
        }

        $raw = $this->httpClient->post($credential, 'CurrentBalance', []);

        return new BalanceResult(
            status: true,
            remainedCredit: (int) $raw['RemainedCredit'],
            currencyCode: 'IRR',
            time: time(),
        );
    }

    // ─── ActiveRoutes ─────────────────────────────────────────────────────────

    /**
     * همگام‌سازی مسیرهای فعال تامین‌کنندگان برای کاهش ریکوئست‌های غیرضروری در زمان جستجو
     *
     * @param int|string $branch شناسه شعبه درخواستی
     * @return ActiveRoutesResult خروجی حاوی وضعیت همگام‌سازی و لیست مسیرهایی که اطلاعات فرودگاه آن‌ها یافت نشده (Unsubmitted)
     */
    public function syncActiveRoutes(int|string $branch): ActiveRoutesResult
    {
        try {
            $credentials = $this->resolveCredentials($branch);
        } catch (CredentialNotFoundException $e) {
            return new ActiveRoutesResult(status: false, unsubmittedItems: []);
        }

        $unsubmitted = [];

        foreach ($credentials as $credential) {
            try {
                $raw = $this->httpClient->post($credential, 'GetActiveRoutes', []);

                if (isset($raw['ErrorMessage']) || ! isset($raw['ActiveRouteList'])) {
                    Log::warning('SepehrFlightLegency::syncActiveRoutes - provider error', [
                        'supplier' => $credential->supplierObjectId,
                        'message'  => $raw['ErrorMessage'] ?? 'No ActiveRouteList',
                    ]);
                    continue;
                }

                foreach ($raw['ActiveRouteList'] as $item) {
                    // یافتن شناسه داخلی دیتابیس با استفاده از کد یاتا
                    $origin      = DB::table('airports')->select('id')->where('iata', $item['OriginIataCode'])->first();
                    $destination = DB::table('airports')->select('id')->where('iata', $item['DestinationIataCode'])->first();

                    $routeData = [
                        'colleague' => $credential->supplierObjectId,
                        'monday'    => $item['Monday'],
                        'tuesday'   => $item['Tuesday'],
                        'wednesday' => $item['Wednesday'],
                        'thursday'  => $item['Thursday'],
                        'friday'    => $item['Friday'],
                        'saturday'  => $item['Saturday'],
                        'sunday'    => $item['Sunday'],
                    ];

                    // اگر مبدا و مقصد در دیتابیس ما موجود بودند، آن را درج یا آپدیت (Upsert) می‌کنیم
                    if ($origin && $destination) {
                        $this->activeRouteRepo->upsert(array_merge($routeData, [
                            'origin'      => $origin->id,
                            'destination' => $destination->id,
                        ]));
                    } else {
                        // در صورتی که دیتای پایه فرودگاه موجود نباشد، آن را در لیست پردازش نشده‌ها می‌گذاریم
                        $unsubmitted[] = array_merge($routeData, [
                            'origin'      => $item['OriginIataCode'],
                            'destination' => $item['DestinationIataCode'],
                        ]);
                    }
                }
            } catch (Throwable $e) {
                Log::error('SepehrFlightLegency::syncActiveRoutes - error', [
                    'supplier' => $credential->supplierObjectId,
                    'message'  => $e->getMessage(),
                ]);
                continue;
            }
        }

        return new ActiveRoutesResult(status: true, unsubmittedItems: $unsubmitted);
    }

    // ─── Transaction ──────────────────────────────────────────────────────────

    /**
     * برگرداندن نام تراکنش مخصوص محیط (ENV)
     */
    public function getTransaction(): string
    {
        return config('services.sepehr.transaction');
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    /**
     * پیدا کردن و حل و فصل Credentials مجاز بر اساس شعبه یا شناسه‌های تامین‌کننده
     *
     * در صورت یافت نشدن اعتبار برای شعبه مورد نظر، سیستم بررسی می‌کند که آیا استفاده
     * از Hub مرکزی (مسیر جایگزین) برای آن شعبه فعال است یا خیر، و در آن صورت توکن‌های هاب را باز می‌گرداند.
     *
     * @param int|string $branch شناسه شعبه
     * @param array|false $supplierIds لیست شناسه‌های تامین‌کننده مشخص (در صورت فیلتر بودن)
     * @return SepehrCredential[] آرایه‌ای از آبجکت‌های احراز هویت
     * @throws CredentialNotFoundException در صورتی که هیچ توکنی یافت نشود
     */
    private function resolveCredentials(int|string $branch, array|false $supplierIds = false): array
    {
        // در صورتی که لیست تامین‌کنندگان مشخص باشد، فقط همان‌ها فیلتر و دریافت می‌شوند
        if ($supplierIds) {
            return array_filter(array_map(
                fn($id) => $this->credentialRepo->getBySupplier($id),
                $supplierIds
            ));

            if (! empty($credentials)) return array_values($credentials);
        }

        // جستجوی توکن‌ها مستقیماً برای شعبه درخواستی
        $credentials = $this->credentialRepo->getByBranch($branch, 'sepehr');

        if (count($credentials) > 0) return $credentials;

        // منطق Fallback به سیستم Hub مرکزی (استفاده از اکانت اصلی در صورت نداشتن اکانت اختصاصی)
        $cleanBranch = (int) str_replace(['b2c-', 'b2b-'], '', (string) $branch);
        $baseOnline  = $this->credentialRepo->getBranchBaseOnline($cleanBranch);

        // بررسی اینکه آیا این شعبه مجاز به استفاده از ظرفیت پایه (BaseOnline/Hub) می‌باشد
        if ($baseOnline === 1) {
            $hubCredentials = $this->credentialRepo->getHubCredentials('sepehr');
            if (count($hubCredentials) > 0) {
                $this->isHub = true; // نشان‌گذاری اینکه درخواست از طریق هاب در حال پردازش است
                return $hubCredentials;
            }
        }

        throw CredentialNotFoundException::forBranch($branch);
    }

    /**
     * برچسب‌گذاری (تگ زدن) پروازهای خام دریافتی با اطلاعات مربوط به تامین‌کننده
     *
     * @param array $flights آرایه پروازهای دریافتی از وب‌سرویس
     * @param SepehrCredential $credential اطلاعات احراز هویت تامین‌کننده پروازها
     * @return array
     */
    private function tagFlights(array $flights, SepehrCredential $credential): array
    {
        return array_map(function ($item) use ($credential) {
            $item['SystemSupplier'] = $credential->supplierObjectId;
            $item['Nira']           = $credential->hasNira;
            return $item;
        }, $flights);
    }

    /**
     * ساخت آرایه استاندارد جهت نمایش خطاهای هر تامین‌کننده به تفکیک
     *
     * @param SepehrCredential $credential تامین‌کننده‌ای که خطا داده است
     * @param string $message پیام خطای مربوطه
     * @return array فرمت استاندارد خطا
     */
    private function buildErrorResult(SepehrCredential $credential, string $message): array
    {
        return [
            'status'        => false,
            'serviceId'     => $credential->id,
            'serviceBranch' => $credential->branch,
            'isHub'         => $credential->isHub,
            'supplier'      => $credential->supplierObjectId,
            'message'       => $message,
        ];
    }

    /**
     * مدیریت و بازیابی خطاها در هنگام فرآیند صدور بلیت (Book)
     *
     * در مواقعی که درخواست اصلی Book به دلیل تایم‌اوت درگیر خطا می‌شود، این متد
     * سعی می‌کند تا با فراخوانی متد GetBookStatus از وضعیت واقعی رزرو در سمت سپهر اطمینان حاصل کند.
     *
     * @param SepehrCredential $credential اطلاعات تامین‌کننده
     * @param BookFlightRequest $request ریکوئست اولیه رزرو
     * @param ProviderException $original خطای اولیه رخ داده
     * @return BookFlightResult نتیجه نهایی بررسی وضعیت رزرو
     */
    private function handleBookFailure(
        SepehrCredential  $credential,
        BookFlightRequest $request,
        ProviderException $original,
    ): BookFlightResult {
        try {
            // فراخوانی متد استعلام وضعیت با شناسه PNR محلی ذخیره شده برای پیشگیری از دو بار رزرو شدن (Double Booking)
            $statusRaw = $this->httpClient->postWithTimeout(
                $credential,
                'BookGetStatus',
                ['YourLocalInventoryPnr' => $request->bookingData['YourLocalInventoryPnr'] ?? ''],
            );

            // رزرو با خطا مواجه شده یا در وضعیت ناموفق/لغو شده است
            if (isset($statusRaw['StatusId']) && (int) $statusRaw['StatusId'] !== 1) {
                return new BookFlightResult(
                    status: false,
                    booking: false,
                    rawResult: $statusRaw,
                    errorCode: '1505-' . $statusRaw['StatusId'],
                    errorMessage: ($request->bookingData['YourLocalInventoryPnr'] ?? '') . ':' . $statusRaw['StatusDesc'] . ':Last Error:' . $original->getMessage() . (isset($statusRaw['FailReason']) ? ' | ' . $statusRaw['FailReason'] : ''),
                );
            }

            // رزرو انجام نشده و پیام خطای مشخصی توسط سپهر برگشت داده شده است
            if (! isset($statusRaw['LocalPnr']) && isset($statusRaw['ErrorMessage'])) {
                return new BookFlightResult(
                    status: false,
                    booking: false,
                    rawResult: $statusRaw,
                    errorCode: '1504-' . ($statusRaw['ExceptionType'] ?? ''),
                    errorMessage: $statusRaw['ErrorMessage'],
                );
            }
        } catch (Throwable) {
        }

        // در صورتی که حتی ریکوئست بازیابی وضعیت نیز با خطا روبرو شود (اختلال شدید شبکه یا API)
        return new BookFlightResult(
            status: false,
            booking: false,
            rawResult: [],
            errorCode: '2002-' . $original->getCode(),
            errorMessage: $original->getMessage() . ' : خطایی رخ داده است. لطفا به واحد IT اطلاع دهید.',
        );
    }
}