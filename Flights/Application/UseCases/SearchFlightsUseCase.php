<?php

namespace App\Services\OTA\Flights\Application\UseCases;

use App\Services\OTA\Flights\Application\Contracts\FlightProviderInterface;
use App\Services\OTA\Flights\Application\DTOs\SearchFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\SearchFlightResult;
use Throwable;
use Illuminate\Support\Facades\Log;

/**
 * مورد کاربرد جستجوی پرواز (Search Flights Use Case)
 * * این کلاس وظیفه هماهنگی و اجرای فرآیند جستجو را بر عهده دارد. 
 * درخواست را از کنترلر یا سرویس والد می‌گیرد، به پرووایدر مربوطه پاس می‌دهد
 * و خطاهای سطح بالا (Top-level Exceptions) را لاگ و مدیریت می‌کند.
 */
class SearchFlightsUseCase
{
    /**
     * تزریق وابستگی پرووایدر پرواز (Injection)
     * @param FlightProviderInterface $flightProvider نماینده سرویس‌دهنده (مثلاً سپهر)
     */
    public function __construct(
        private readonly FlightProviderInterface $flightProvider
    ) {}

    /**
     * اجرای عملیات اصلی جستجو
     * * @param SearchFlightRequest $request آبجکت امن حاوی پارامترهای جستجو
     * @return SearchFlightResult آبجکت نتیجه حاوی لیست پروازها
     * @throws Throwable در صورت بروز خطای سیستمی که در لایه‌های پایین‌تر هندل نشده باشد
     */
    public function execute(SearchFlightRequest $request): SearchFlightResult
    {
        try {
            // تفویض اختیار (Delegation) به لایه زیرساخت برای انجام جستجو
            return $this->flightProvider->search($request);

        } catch (Throwable $e) {
            // لاگ کردن خطاهای بحرانی برای پیگیری در سیستم مانیتورینگ
            Log::error('SearchFlightsUseCase Error:', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }
}