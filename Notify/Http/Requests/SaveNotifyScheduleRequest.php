<?php

namespace App\Services\Notify\Http\Requests;

use App\Services\Notify\Models\NotifySchedule;
use App\Services\Notify\NotifyTime;
use Illuminate\Validation\Rule;

class SaveNotifyScheduleRequest extends NotifyRequest
{
    public function rules(): array
    {
        return [
            'is_active' => ['sometimes', 'boolean'],
            'period' => ['sometimes', 'array', 'min:1'],
            'period.*' => [Rule::in(NotifyTime::DAYS)],
            'at_time' => ['sometimes', 'string', self::TIME],
            'platform' => ['sometimes', 'array', 'min:1'],
            'platform.*' => ['distinct'],
        ];
    }
}
