<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار قیمت پرواز (Fare Price Value Object)
 * استانداردسازی و تفکیک تمام اجزای قیمتی یک بلیت از جمله پایه، مالیات و کمیسیون.
 */
final readonly class FarePrice
{
    /**
     * @param int $baseFare قیمت پایه بلیت (بدون مالیات و عوارض)
     * @param int $tax میزان مالیات و عوارض پرواز
     * @param int $markup مبلغ سود افزوده (مارک‌آپ) آژانس/شعبه
     * @param int $totalFare قیمت کل پرواز (پایه + مالیات)
     * @param int $payable مبلغ نهایی قابل پرداخت توسط مشتری
     * @param float $commissionPercentage درصد کمیسیون تعیین شده برای این بلیت
     * @param int $commissionFinal مبلغ نهایی کمیسیون پس از محاسبات
     * @param int $commissionPrice مبلغ پایه کمیسیون تعیین شده توسط تامین‌کننده
     */
    public function __construct(
        public int       $baseFare,
        public int       $tax,
        public int       $markup,
        public int       $totalFare,
        public int       $payable,
        public float     $commissionPercentage,
        public int       $commissionFinal,
        public int       $commissionPrice,
    ) {}
}