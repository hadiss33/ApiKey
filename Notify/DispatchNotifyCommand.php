<?php

namespace App\Services\Notify;

use App\Services\Notify\Models\NotifySchedule;
use Illuminate\Console\Command;

/** زمان‌بندی‌های سررسیدشده را به صف می‌فرستد؛ UPDATE اتمیک روی last_run_on جلوی ارسال دوباره را می‌گیرد. */
class DispatchNotifyCommand extends Command
{
    protected $signature = 'notify:dispatch';

    protected $description = 'Queue due operator notifications';

    public function handle(): int
    {
        $now = now(NotifyTime::ZONE);
        $today = $now->toDateString();
        $notRunToday = fn ($q) => $q->whereNull('last_run_on')->orWhere('last_run_on', '<', $today);
        $count = 0;

        NotifySchedule::query()
            ->whereNotNull('operator_id')
            ->where('is_active', true)
            ->where('at_time', '<=', $now->format('H:i'))
            ->whereRaw('(period & ?) <> 0', [NotifyTime::todayBit($now)])
            ->where($notRunToday)
            ->whereHas('type', fn ($q) => $q->where('is_active', true))
            ->chunkById(200, function ($schedules) use ($today, $notRunToday, &$count) {
                foreach ($schedules as $schedule) {
                    $claimed = NotifySchedule::query()->whereKey($schedule->id)->where($notRunToday)->update(['last_run_on' => $today]);

                    if ($claimed === 1) {
                        SendNotifyJob::dispatch($schedule->id);
                        $count++;
                    }
                }
            });

        $this->info("queued: {$count}");

        return self::SUCCESS;
    }
}
