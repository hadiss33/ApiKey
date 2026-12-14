<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors;

use RuntimeException;

/**
 * خطای یک درخواست نیرا. detail متن خود نیرا/شبکه است که قبلاً از رمز پاک شده؛ مال لاگ و اپراتور است، نه مشتری.
 * عمداً previous ندارد: پیام ConnectionException آدرس کامل با رمز را دارد.
 */
final class NiraException extends RuntimeException
{
    public function __construct(
        public readonly NiraError $error,
        public readonly string $method,
        public readonly string $detail = '',
    ) {
        parent::__construct(trim("Nira {$method}: {$error->value} {$detail}"));
    }

    public function userMessage(): string
    {
        return __($this->error->translationKey());
    }
}
