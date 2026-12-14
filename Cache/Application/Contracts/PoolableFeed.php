<?php

namespace App\Services\OTA\Cache\Application\Contracts;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Application\DTOs\FeedFailed;
use App\Services\OTA\Cache\Application\DTOs\FeedResult;
use Illuminate\Http\Client\Pool;

/**
 * Feedی که درخواست جستجویش را می‌توان هم‌زمان با بقیه (Http::pool) فرستاد: ساخت درخواست و تفسیر پاسخ جدا از هم.
 */
interface PoolableFeed extends SupplierFeed
{
    public function pooledRequest(Pool $pool, string $as, ApplicationInterface $account, string $origin, string $destination, string $date, ?int $timeout = null): void;

    /**
     * @param  mixed  $response  Response یا Throwable برگشته از pool
     *
     * @throws FeedFailed
     */
    public function resultFrom(ApplicationInterface $account, mixed $response, array $previous): FeedResult;
}
