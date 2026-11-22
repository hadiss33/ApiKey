<?php

namespace App\Services\Cartable\Domain;

/** کاربر جاری کارتابل: نوع (operator|colleague)، شناسه و شعبه‌ی request */
final class Actor
{
    public function __construct(
        public readonly string $type,
        public readonly int $id,
        public readonly int $branch,
    ) {}

    public function isOperator(): bool
    {
        return $this->type === 'operator';
    }
}
