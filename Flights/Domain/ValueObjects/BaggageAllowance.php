<?php

namespace App\Services\OTA\Flights\Domain\ValueObjects;

/**
 * شیء مقدار جزئیات بار مجاز (Baggage Allowance Value Object)
 * تعیین دقیق تعداد و وزن بارِ همراه مسافر به تفکیک بار کابین (Hand) و بار تحویلی (Trunk).
 */
final readonly class BaggageAllowance
{
    /**
     * @param int|false $trunkNumber تعداد بسته‌های بار تحویلی (چمدان بار)
     * @param int|false $trunkWeight مجموع وزن مجاز بار تحویلی (معمولاً به کیلوگرم)
     * @param int|false $handNumber تعداد بسته‌های بار داخل کابین (بار دستی)
     * @param int|false $handWeight مجموع وزن مجاز بار داخل کابین
     */
    public function __construct(
        public int|false $trunkNumber,
        public int|false $trunkWeight,
        public int|false $handNumber,
        public int|false $handWeight,
    ) {}
}