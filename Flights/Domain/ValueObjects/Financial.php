<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار مالی (Financial Value Object)
 * تجمیع و استانداردسازی تمام مبالغ و ساختارهای مالی مرتبط با کلاس پروازی.
 */
final readonly class Financial
{
    /**
     * @param int $citizenPriceAddition مبلغ افزوده برای شهروندان خاص
     * @param bool $commissionPercentage آیا کمیسیون به صورت درصدی محاسبه می‌شود؟
     * @param string $transaction نوع یا شناسه تراکنش مرتبط
     * @param bool $membershipRight حق عضویت یا دسترسی خاص به این نرخ
     * @param FarePrice $adult اطلاعات قیمتی (شامل پایه، مالیات و کل) برای بزرگسال
     * @param FarePrice $child اطلاعات قیمتی برای کودک
     * @param FarePrice $infant اطلاعات قیمتی برای نوزاد
     * @param RoundtripFare|false $roundtripFare اطلاعات قیمتی ویژه پروازهای رفت و برگشت
     */
    public function __construct(
        public int            $citizenPriceAddition,
        public bool           $commissionPercentage,
        public string         $transaction,
        public bool           $membershipRight,
        public FarePrice      $adult,
        public FarePrice      $child,
        public FarePrice      $infant,
        public RoundtripFare|false $roundtripFare = false,
    ) {}
}