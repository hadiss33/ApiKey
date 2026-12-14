<?php

namespace App\Services\OTA\Cache\Infrastructure\Jobs;

use App\Services\OTA\Cache\Application\Services\SlotRefresher;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * به‌روزرسانی slotهای «اجاره‌شده»ی یک حساب. تلاش دوباره ندارد: slotی که تمام نشد با پایان اجاره خودش دوباره سررسید می‌شود.
 * timeout کمتر از --timeout=300 ورکر snailJob؛ اگر وقت تمام شد بقیه برای دقیقه‌ی بعد آزاد می‌شوند.
 */
class RefreshSlotsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 280;

    private const BUDGET_SECONDS = 240;

    /** @param  list<int>  $slotIds */
    public function __construct(public readonly int $accountId, public readonly array $slotIds)
    {
    }

    public function handle(SlotRefresher $refresher, AccountRepository $accounts): void
    {
        try {
            $this->refreshSlots($refresher, $accounts);
        } finally {
            // دسته‌ی بعدی این حساب می‌تواند فرستاده شود (Dispatcher)
            app(\App\Services\OTA\Cache\Infrastructure\Redis\CacheRedis::class)->release("batch:{$this->accountId}");
        }
    }

    private function refreshSlots(SlotRefresher $refresher, AccountRepository $accounts): void
    {
        $account = $accounts->findActive($this->accountId);
        $started = microtime(true);
        $slots = CacheSlot::query()->whereIn('id', $this->slotIds)->where('application_interface_id', $this->accountId)->get();

        $done = [];
        foreach ($slots as $slot) {
            if (microtime(true) - $started > self::BUDGET_SECONDS) {
                // بقیه همین الان دوباره سررسید شوند (منتظر پایان اجاره نمانند)
                CacheSlot::query()->whereIn('id', array_diff($slots->pluck('id')->all(), $done))->update(['next_due_at' => now()]);
                break;
            }
            $refresher->refresh($slot, account: $account);
            $done[] = $slot->id;
        }
    }
}
