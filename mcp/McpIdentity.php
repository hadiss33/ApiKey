<?php

namespace App\Services\Mcp;

/** صاحب توکن. شعبه و اپراتور فقط از این‌جا می‌آیند، هرگز از آرگومان مدل یا هدر کلاینت. */
final class McpIdentity
{
    public function __construct(
        public readonly int $tokenId,
        public readonly int $tenantId,
        /** ردیف خام اپراتور، به همان شکلی که authWithJwt به کنترلرها می‌دهد */
        public readonly object $operator,
        public readonly bool $canWrite,
    ) {}

    /** مهمان سایت: بدون توکن و اپراتور، فقط ابزارهای عمومی */
    public static function guest(int $tenantId): self
    {
        return new self(0, $tenantId, (object) ['id' => TokenService::PUBLIC_OPERATOR, 'is_admin' => 0, 'access' => null], false);
    }

    /** توکن عمومی شعبه (ویجت سایت): هیچ اپراتور و دسترسی پنلی پشت آن نیست */
    public function isPublic(): bool
    {
        return (int) $this->operator->id === TokenService::PUBLIC_OPERATOR;
    }
}
