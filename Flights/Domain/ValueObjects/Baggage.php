<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار بار مجاز پرواز (Baggage Value Object)
 * تجمیع اطلاعات بار مجاز برای رده‌های سنی مختلف مسافران در یک پرواز.
 */
final readonly class Baggage
{
    /**
     * @param BaggageAllowance $adult شیء مقدار بار مجاز برای مسافر بزرگسال
     * @param BaggageAllowance $child شیء مقدار بار مجاز برای مسافر کودک
     * @param BaggageAllowance $infant شیء مقدار بار مجاز برای مسافر نوزاد
     */
    public function __construct(
        public BaggageAllowance $adult,
        public BaggageAllowance $child,
        public BaggageAllowance $infant,
    ) {}
}