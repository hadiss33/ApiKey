<?php

namespace App\Services\Notify\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Notify\Models\NotifySchedule;
use App\Services\Notify\Models\NotifyType;
use App\Services\Notify\NotifyTime;
use Illuminate\Http\Request;

/** اپراتور و شعبه فقط از attribute میدلورها خوانده می‌شود، نه از ورودی کاربر. */
abstract class NotifyController extends Controller
{
    protected function operatorId(Request $request): int
    {
        $operator = $request->attributes->get('operator');

        return (int) (is_object($operator) ? $operator->id : ($operator['id'] ?? 0));
    }

    protected function tenant(Request $request): int
    {
        return (int) $request->attributes->get('branch');
    }

    protected function scheduleData(?NotifySchedule $schedule, NotifyType $type): ?array
    {
        return $schedule ? [
            'period' => NotifyTime::toDays($schedule->period),
            'at_time' => $schedule->at_time,
            'platform' => $type->orderChannels($schedule->platform),
        ] : null;
    }
}
