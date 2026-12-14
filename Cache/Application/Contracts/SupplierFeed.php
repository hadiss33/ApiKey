<?php

namespace App\Services\OTA\Cache\Application\Contracts;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;

/**
 * پورت یک تأمین‌کننده برای کش. هر پیاده‌سازی دقیقاً همان درخواست‌های امروز کد زنده را می‌زند
 * و پاسخ خام را بدون تغییر برمی‌گرداند (خروجی جستجو بعداً با همان mapper فعلی ساخته می‌شود).
 */
interface SupplierFeed
{
    public function service(): string;

    /**
     * آیا این تأمین‌کننده فهرست (مسیر، تاریخ)های دارای پرواز را می‌دهد؟
     * false = slot فقط به‌خواست جستجوی کاربر ساخته می‌شود (راویس) و تا وقتی کسی جستجو می‌کند تازه می‌ماند.
     */
    public function discoversRoutes(): bool;

    /**
     * کشف (مسیر، تاریخ)هایی که پرواز دارند.
     *
     * @return list<array{origin:string, destination:string, date:string}>  IATA و Y-m-d
     *
     * @throws FeedFailed
     */
    public function discover(ApplicationInterface $account, string $from, string $to): array;

    /**
     * جستجوی یک (مسیر، تاریخ).
     *
     * @param  array<string, array{price:int|null, checked_at:\Illuminate\Support\Carbon|null}>  $previous
     *         کلاس‌های دفعه‌ی قبل با کلید «شماره‌ی پرواز|Y-m-d H:i|کلاس»
     *
     * @throws FeedFailed
     */
    public function refresh(ApplicationInterface $account, string $origin, string $destination, string $date, array $previous): FeedResult;

    /**
     * ثبت نتیجه‌ی کشف در جدول مسیر فعال همان تأمین‌کننده.
     *
     * @param  list<array{origin:string, destination:string, date:string}>  $routes
     */
    public function syncActiveRoutes(ApplicationInterface $account, array $routes): void;

    /**
     * وضعیت مسیر در جدول مسیر فعال: ضریب دستی و جستجوی ۷ روز و پاسخ خالی پیاپی.
     *
     * @return array{factor: float, searches_7d: int, empty_streak: int}
     */
    public function routeState(ApplicationInterface $account, string $origin, string $destination): array;

    /** ثبت «پرواز داشت / خالی بود» برای مسیر در جدول مسیر فعال */
    public function recordRouteResult(ApplicationInterface $account, string $origin, string $destination, bool $found): void;
}
