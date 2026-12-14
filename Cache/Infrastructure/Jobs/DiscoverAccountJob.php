<?php

namespace App\Services\OTA\Cache\Infrastructure\Jobs;

use App\Services\OTA\Cache\Application\Services\Discovery;
use App\Services\OTA\Cache\Application\Services\Dispatcher;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** کشف یک حساب (نیرا: یک درخواست NRSCWS برای کل ۱۲۰ روز). */
class DiscoverAccountJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 700; // کشف تکه‌تکه: ۵ درخواست NRSCWS با timeout تا ۱۲۰ ثانیه

    public function __construct(public readonly int $accountId, public readonly bool $warm = false)
    {
    }

    public function handle(Discovery $discovery, AccountRepository $accounts): void
    {
        $account = $accounts->findActive($this->accountId);
        if ($account !== null) {
            // warm: بعد از کشف موفق، slotهای هنوز-پرنشده فوراً (نه با آهنگ ۲۰ تا در دقیقه) پر می‌شوند
            if ($discovery->run($account) && $this->warm) {
                app(Dispatcher::class)->warm($this->accountId);
            }
        }
    }
}
