<?php

namespace App\Services\OTA\Cache\Infrastructure\Jobs;

use App\Services\OTA\Cache\Application\Services\BulkRefresher;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** دریافت یک‌جای یک بازه‌ی تاریخ برای یک حساب. */
class BulkRefreshJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 700;

    public function __construct(public readonly int $accountId, public readonly int $fromDay, public readonly int $toDay)
    {
    }

    /** پاسخ V18 چند هزار پرواز است؛ با memory_limit پیش‌فرض ۱۲۸MB جاب با «Allowed memory size exhausted» می‌مرد */
    private const MEMORY = '512M';

    public function handle(BulkRefresher $bulk, AccountRepository $accounts): void
    {
        if (self::bytes((string) ini_get('memory_limit')) < self::bytes(self::MEMORY) && ini_get('memory_limit') !== '-1') {
            ini_set('memory_limit', self::MEMORY);
        }

        $account = $accounts->findActive($this->accountId);
        if ($account !== null) {
            $bulk->run($account, $this->fromDay, $this->toDay);
        }
    }

    private static function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
