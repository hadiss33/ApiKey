<?php

namespace App\Services\OTA\Cache\Application\Contracts;

/** Feedی که پاسخ آن به نوع کاربر بستگی دارد؛ برای هر نوع (variant) slot و پاسخ جدا نگه داشته می‌شود. */
interface VariantFeed extends SupplierFeed
{
    /** @return list<string>  نسخه‌هایی که ورکر از پیش پر می‌کند */
    public function variants(): array;

    public function withVariant(string $variant): static;
}
