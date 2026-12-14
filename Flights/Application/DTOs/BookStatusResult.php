<?php

namespace App\Services\OTA\Flights\Application\DTOs;

/**
 * کپسوله کردن نتیجه استعلام وضعیت رزرو
 * * خروجی این کلاس به سیستم می‌گوید که سرنوشت یک رزرو معلق چه شده است.
 */
final readonly class BookStatusResult
{
    /**
     * @param bool $status آیا فراخوانی وضعیت با موفقیت انجام شد؟ (لزوماً به معنای صدور بلیت نیست)
     * @param int|false $statusId کد وضعیت استاندارد سیستم تامین‌کننده (مثلاً 1 = صادر شده)
     * @param ?string      $statusDesc شرح وضعیت به صورت متنی
     * @param ?string      $localPnr شماره PNR در صورت صدور موفق
     * @param ?string      $failReason دلیل شکست رزرو (در صورتی که وضعیت نشان‌دهنده خطا باشد)
     * @param array $rawResult دیتای خام دریافتی از وب‌سرویس
     * @param string|null $errorCode کد خطا (اگر در ارتباط با API مشکلی رخ دهد)
     * @param string|null $errorMessage پیام خطا
     */
    public function __construct(
        public bool          $status,
        public int|false     $statusId,
        public ?string       $statusDesc,
        public ?string       $localPnr,
        public ?string       $failReason,
        public array         $rawResult,
        public ?string       $errorCode = null,
        public ?string       $errorMessage = null,
    ) {}
}