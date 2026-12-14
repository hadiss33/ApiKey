<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن نتیجه عملیات قفل کردن پرواز (Lock Result)
 * * این آبجکت وضعیت موفقیت یا شکست قفل شدن صندلی را به لایه‌های بالاتر گزارش می‌دهد.
 */
final readonly class LockFlightResult
{
    /**
     * @param bool $status وضعیت نهایی (true = موفق، false = ناموفق)
     * @param string|false $lockId شناسه قفل (Lock ID) که از تامین‌کننده دریافت شده است (در صورت موفقیت)
     * @param array $rawResult آرایه خام نتیجه دریافتی از وب‌سرویس جهت لاگ‌برداری
     * @param string|null $errorCode کد خطای استاندارد شده (در صورت شکست)
     * @param string|null $errorMessage متن خطای قابل نمایش یا پیگیری (در صورت شکست)
     */
    public function __construct(
        public bool          $status,
        public ?string  $lockId,
        public array         $rawResult,
        public ?string       $errorCode = null,
        public ?string       $errorMessage = null,
    ) {}
}