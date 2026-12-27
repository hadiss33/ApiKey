<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\McpIdentity;

/**
 * متدی که روت آماده ندارد و خودش اجرا می‌شود. خروجی را خود handler کوتاه و فیلدبه‌فیلد می‌سازد:
 * هرگز ساختار خام سرویس‌ها (قیمت خرید، تأمین‌کننده، ...) را برنگردانید.
 */
interface ToolHandler
{
    /** @param array<string, mixed> $args آرگومان‌های اعتبارسنجی‌شده */
    public function handle(array $args, McpIdentity $who): array;
}
