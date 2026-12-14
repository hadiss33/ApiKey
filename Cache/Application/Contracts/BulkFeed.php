<?php

namespace App\Services\OTA\Cache\Application\Contracts;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;

/** Feedی که همه‌ی مسیرهای یک بازه‌ی تاریخ را یک‌جا می‌دهد (به‌جای یک درخواست برای هر slot). */
interface BulkFeed extends SupplierFeed
{
    public function bulkEnabled(): bool;

    /** @return list<array{0:int, 1:int, 2:int}>  [از روز، تا روز، هر چند دقیقه] */
    public function bulkWindows(): array;

    /**
     * @return array{routes: array<string, array>, requests: int}  routes: «مبدأ|مقصد|Y-m-d» ⇒ داده‌ی خام آن slot
     *
     * @throws FeedFailed
     */
    public function fetchRange(ApplicationInterface $account, string $from, string $to): array;

    /** داده‌ی خام یک slot از fetchRange ([] = بدون پرواز) ⇒ نتیجه‌ی عادی refresh */
    public function resultFor(array $raw, array $previous): FeedResult;
}
