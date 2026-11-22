<?php

namespace App\Services\Cartable\Domain;

use RuntimeException;

/** خطای قابل‌نمایش کارتابل؛ پیام کلید lang است و کنترلر آن را به قالب error تبدیل می‌کند. */
final class CartableException extends RuntimeException
{
    private function __construct(string $key, public readonly int $status, public readonly int $errorCode)
    {
        parent::__construct($key);
    }

    public static function notFound(string $key = 'cartable.not_found'): self
    {
        return new self($key, 404, 4040);
    }

    public static function forbidden(string $key = 'cartable.forbidden'): self
    {
        return new self($key, 403, 4030);
    }

    public static function invalid(string $key): self
    {
        return new self($key, 422, 4220);
    }
}
