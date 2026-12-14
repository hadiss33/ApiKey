<?php

namespace App\Services\OTA\Flights\Domain\Exceptions;

class CredentialNotFoundException extends ProviderException
{
    /**
 * استثنای عدم یافتن دسترسی (Credential Not Found)
 * * زمانی پرتاب می‌شود که سیستم برای انجام یک عملیات (مثل رزرو یا جستجو) 
 * هیچ دسترسیِ معتبری (اعم از دسترسی اختصاصی یا Hub) برای شعبه مربوطه پیدا نکند.
 */

    public static function forBranch(int|string $branch): self
    {
        return new self(
            message: "Api Not Found!",
            providerCode: '2007',
        );
    }

    public static function noSupplierSelected(): self
    {
        return new self(
            message: 'هیچ تامین کننده ای برای ارسال درخواست انتخاب نشده است.',
            providerCode: '2004',
        );
    }
}