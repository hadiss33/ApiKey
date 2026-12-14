<?php

namespace App\Services\OTA\Flights\Domain\Exceptions;

use RuntimeException;

class ProviderException extends RuntimeException
{

/**
 * استثنای خطای تامین‌کننده (Provider Exception)
 * * زمانی پرتاب می‌شود که وب‌سرویس خارجی (تامین‌کننده) خطایی بازگرداند 
 * که مربوط به منطق بیزینسِ آن سرویس است (مثل خطای اعتباری یا خطای نامعتبر بودن درخواست).
 */

    public function __construct(
        string          $message,
        private string  $providerCode = '',
        int             $code = 0,
        ?\Throwable     $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getProviderCode(): string
    {
        return $this->providerCode;
    }
}