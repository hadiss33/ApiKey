<?php

namespace App\Services\Notify;

use App\Services\Notify\Models\NotifySchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** یک تلاش؛ تلاش دوباره پیام تکراری می‌ساخت. */
class SendNotifyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $scheduleId)
    {
        $this->onQueue('snailJob');
    }

    public function handle(NotifySender $sender): void
    {
        $schedule = NotifySchedule::query()->whereKey($this->scheduleId)->where('is_active', true)->first();

        if ($schedule) {
            $sender->send($schedule);
        }
    }
}
