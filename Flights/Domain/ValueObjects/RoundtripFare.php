<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار قیمت‌های رفت‌وبرگشت (Roundtrip Fare Value Object)
 * مدیریت قیمت‌گذاری‌های تفکیک شده پروازهای دوطرفه (مبدا به مقصد و بالعکس).
 */
final readonly class RoundtripFare
{
    /**
     * @param FarePrice $fromOriginAdult قیمت مسیر رفت برای مسافر بزرگسال
     * @param FarePrice $fromOriginChild قیمت مسیر رفت برای مسافر کودک
     * @param FarePrice $fromOriginInfant قیمت مسیر رفت برای مسافر نوزاد
     * @param FarePrice $fromDestinationAdult قیمت مسیر برگشت برای مسافر بزرگسال
     * @param FarePrice $fromDestinationChild قیمت مسیر برگشت برای مسافر کودک
     * @param FarePrice $fromDestinationInfant قیمت مسیر برگشت برای مسافر نوزاد
     */
    public function __construct(
        public FarePrice $fromOriginAdult,
        public FarePrice $fromOriginChild,
        public FarePrice $fromOriginInfant,
        public FarePrice $fromDestinationAdult,
        public FarePrice $fromDestinationChild,
        public FarePrice $fromDestinationInfant,
    ) {}
}