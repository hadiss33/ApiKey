<?php

namespace App\Services\OTA\Flights\Application\Contracts;

use App\Services\OTA\Flights\Application\DTOs\SearchFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\BookFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\SearchFlightResult;
use App\Services\OTA\Flights\Application\DTOs\BookFlightResult;
use App\Services\OTA\Flights\Application\DTOs\BalanceResult;
use App\Services\OTA\Flights\Application\DTOs\ActiveRoutesResult;
use App\Services\OTA\Flights\Application\DTOs\LockFlightRequest;
use App\Services\OTA\Flights\Application\DTOs\LockFlightResult;
use App\Services\OTA\Flights\Application\DTOs\BookStatusRequest;
use App\Services\OTA\Flights\Application\DTOs\BookStatusResult;

/**
 * قرارداد اصلی تامین‌کنندگان پرواز (Flight Provider Contract)
 * * هر سرویس‌دهنده خارجی (مثل سپهر، نیرا، راویس و ...) برای اتصال به سیستم OTA 
 * موظف است این اینترفیس و متدهای آن را پیاده‌سازی کند. این کار باعث می‌شود 
 * هسته سیستم به هیچ سرویس خاصی وابسته نباشد (رعایت اصل Dependency Inversion).
 */
interface FlightProviderInterface
{
    /**
     * جستجوی پروازهای موجود بر اساس فیلترهای درخواستی
     */
    public function search(SearchFlightRequest $request): SearchFlightResult;
 
    /**
     * قفل کردن صندلی پرواز (مرحله قبل از رزرو نهایی)
     */
    public function lock(LockFlightRequest $request): LockFlightResult;
 
    /**
     * ثبت رزرو نهایی و صدور بلیت در سیستم تامین‌کننده
     */
    public function book(BookFlightRequest $request): BookFlightResult;
 
    /**
     * استعلام وضعیت یک رزرو خاص (آیا صادر شده، خطا خورده یا در حال پردازش است؟)
     */
    public function getBookStatus(BookStatusRequest $request): BookStatusResult;
 
    /**
     * دریافت موجودی حساب (Credit/Balance) آژانس نزد تامین‌کننده
     */
    public function getBalance(int $supplierId): BalanceResult;
 
    /**
     * همگام‌سازی و دریافت لیست مسیرهای پروازی فعال (Active Routes) از تامین‌کننده
     */
    public function syncActiveRoutes(int|string $branch): ActiveRoutesResult;
 
    /**
     * دریافت اطلاعات تراکنش‌های مالی اخیر (در صورت پشتیبانی تامین‌کننده)
     */
    public function getTransaction(): string;
}