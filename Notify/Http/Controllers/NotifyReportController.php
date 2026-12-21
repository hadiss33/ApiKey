<?php

namespace App\Services\Notify\Http\Controllers;

use App\Facades\ApiResponse;
use App\Models\Official\Operators\Operator;
use App\Services\Notify\Http\Requests\SaveNotifyScheduleRequest;
use App\Services\Notify\Models\NotifySchedule;
use App\Services\Notify\Models\NotifyType;
use App\Services\Notify\NotifySender;
use App\Services\Notify\NotifyTime;
use App\Services\Notify\OperatorAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** اپراتور: دیدن گزارش‌های مجاز، فعال‌کردن حداکثر سه تا و تنظیم زمان و اولویت کانال. */
class NotifyReportController extends NotifyController
{
    public const MAX_ACTIVE = 3;

    public function __construct(
        private readonly OperatorAccess $access,
        private readonly NotifySender $sender,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);

        if (! $operator = $this->access->find($this->operatorId($request), $tenant)) {
            return ApiResponse::error(403, __('notify.error.forbidden'));
        }

        $types = NotifyType::query()->visibleTo((int) $operator->id, $operator->group)->with('defaultSchedule')->orderBy('id')->get();
        $own = NotifySchedule::query()->where('operator_id', $operator->id)->where('tenant_id', $tenant)
            ->get()->keyBy('notify_type_id');
        $active = $own->filter(fn (NotifySchedule $s) => $s->is_active && $types->contains('id', $s->notify_type_id))->count();

        return ApiResponse::items(
            $types->map(fn (NotifyType $type) => $this->data($type, $own->get($type->id)))->all(),
            ['max_active' => self::MAX_ACTIVE, 'active' => $active],
        );
    }

    public function update(SaveNotifyScheduleRequest $request, int $id): JsonResponse
    {
        $tenant = $this->tenant($request);

        if (! $operator = $this->access->find($this->operatorId($request), $tenant)) {
            return ApiResponse::error(403, __('notify.error.forbidden'));
        }

        if (! $type = NotifyType::query()->visibleTo((int) $operator->id, $operator->group)->with('defaultSchedule')->find($id)) {
            return ApiResponse::error(404, __('notify.error.not_found'));
        }

        $notAllowed = array_diff($request->validated('platform', []), $type->channelList());

        if ($notAllowed) {
            return ApiResponse::error(422, __('notify.error.channel_not_allowed', ['channels' => implode(', ', $type->channelList())]), 4220, [], ['fields' => ['platform' => [implode(', ', $notAllowed)]]]);
        }

        $schedule = DB::transaction(fn () => $this->save($operator, $tenant, $type, $request->validated()));

        return $schedule
            ? ApiResponse::payload($this->data($type, $schedule))
            : ApiResponse::error(422, __('notify.error.max_active', ['max' => self::MAX_ACTIVE]));
    }

    /** ارسال همین لحظه به خود اپراتور (زمان‌بندی را عوض نمی‌کند) */
    public function send(Request $request, int $id): JsonResponse
    {
        $schedule = NotifySchedule::query()
            ->where('notify_type_id', $id)
            ->where('operator_id', $this->operatorId($request))
            ->where('tenant_id', $this->tenant($request))
            ->first();

        if (! $schedule) {
            return ApiResponse::error(404, __('notify.error.not_activated'));
        }

        $result = $this->sender->send($schedule);

        return ApiResponse::payload($result + ['status_title' => __('notify.status.' . $result['status'])]);
    }

    /** null = سقف گزارش فعال پر است */
    private function save(Operator $operator, int $tenant, NotifyType $type, array $data): ?NotifySchedule
    {
        $rows = NotifySchedule::query()->where('operator_id', $operator->id)->where('tenant_id', $tenant)->lockForUpdate()->get();
        $schedule = $rows->firstWhere('notify_type_id', $type->id);
        $base = $schedule ?? $type->defaultSchedule;
        $wasActive = (bool) $schedule?->is_active;
        // اولین ذخیره بدون is_active یعنی فعال‌کردن
        $active = (bool) ($data['is_active'] ?? $schedule?->is_active ?? true);

        if ($active && ! $wasActive) {
            // فقط گزارش‌هایی شمرده می‌شوند که اپراتور هنوز می‌بیند
            $visible = NotifyType::query()->visibleTo((int) $operator->id, $operator->group)->pluck('id');
            $used = $rows->where('is_active', true)->whereIn('notify_type_id', $visible)->count();

            if ($used >= self::MAX_ACTIVE) {
                return null;
            }
        }

        $atTime = $data['at_time'] ?? $base?->at_time ?? '09:00';
        $restart = ! $schedule || $schedule->at_time !== $atTime || ($active && ! $wasActive);

        $schedule ??= new NotifySchedule(['notify_type_id' => $type->id, 'operator_id' => $operator->id, 'tenant_id' => $tenant]);
        $schedule->fill([
            'period' => isset($data['period']) ? NotifyTime::toMask($data['period']) : ($base?->period ?? NotifyTime::ALL_DAYS),
            'at_time' => $atTime,
            'platform' => implode(',', $type->orderChannels($data['platform'] ?? $base?->platform)),
            'is_active' => $active,
        ]);

        if ($restart && ($today = NotifyTime::passedToday($atTime))) {
            $schedule->last_run_on = $today;
        }

        $schedule->save();

        return $schedule;
    }

    private function data(NotifyType $type, ?NotifySchedule $own): array
    {
        return [
            'id' => $type->id,
            'title' => $type->title,
            'is_active' => (bool) $own?->is_active,
            'channels' => $type->channelList(),
        ] + (array) $this->scheduleData($own ?? $type->defaultSchedule, $type);
    }
}
