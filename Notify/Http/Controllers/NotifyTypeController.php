<?php

namespace App\Services\Notify\Http\Controllers;

use App\Facades\ApiResponse;
use App\Services\Notify\Http\Requests\SaveNotifyTypeRequest;
use App\Services\Notify\Models\NotifySchedule;
use App\Services\Notify\Models\NotifyType;
use App\Services\Notify\NotifyTime;
use App\Services\Notify\OperatorAccess;
use App\Services\Notify\NotifyReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** مدیر فنی: تعریف گزارش، پارامترها، گروه اپراتور و زمان پیش‌فرض. */
class NotifyTypeController extends NotifyController
{
    public function __construct(private readonly OperatorAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $types = NotifyType::query()->with(['params', 'defaultSchedule', 'assignments'])->orderBy('id')->get();
        return ApiResponse::items($types->map(fn (NotifyType $t) => $this->data($t))->all(), ['functions' => NotifyReports::catalog()]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $type = NotifyType::query()->find($id);

        return $type ? ApiResponse::payload($this->data($type)) : $this->notFound();
    }

    public function store(SaveNotifyTypeRequest $request): JsonResponse
    {
        return $this->denied($request)
            ?? ApiResponse::payload($this->data($this->save(new NotifyType, $request->validated())), [], 201);
    }

    public function update(SaveNotifyTypeRequest $request, int $id): JsonResponse
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $type = NotifyType::query()->find($id);

        return $type ? ApiResponse::payload($this->data($this->save($type, $request->validated()))) : $this->notFound();
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $type = NotifyType::query()->find($id);

        if (! $type) {
            return $this->notFound();
        }

        // پارامترها و زمان‌بندی‌ها با کلید خارجی پاک می‌شوند
        $type->delete();

        return ApiResponse::payload(['id' => $id]);
    }

    private function denied(Request $request): ?JsonResponse
    {
        return $this->access->isManager($this->operatorId($request), $this->tenant($request))
            ? null
            : ApiResponse::error(403, __('notify.error.manager_only'));
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error(404, __('notify.error.not_found'));
    }

    private function save(NotifyType $type, array $data): NotifyType
    {
        return DB::transaction(function () use ($type, $data) {
            $type->fill([
                'type' => $data['type'],
                'title' => $data['title'],
                'channels' => implode(',', $this->channels($data['channels'])),
                'operator_group' => $data['operator_group'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ])->save();

            $type->params()->delete();

            foreach ($data['params'] ?? [] as $param) {
                $type->params()->create([
                    'type' => $param['type'],
                    'key' => $param['key'],
                    'value' => is_bool($param['value']) ? (string) (int) $param['value'] : (string) $param['value'],
                ]);
            }

            NotifySchedule::query()->updateOrCreate(
                ['notify_type_id' => $type->id, 'operator_id' => null, 'tenant_id' => null],
                [
                    'period' => NotifyTime::toMask($data['schedule']['period']),
                    'at_time' => $data['schedule']['at_time'],
                    'platform' => implode(',', $type->orderChannels($data['schedule']['platform'] ?? [])),
                ],
            );

            $type->assignments()->delete();

            foreach ($data['operator_ids'] ?? [] as $operatorId) {
                NotifySchedule::query()->create([
                    'notify_type_id' => $type->id,
                    'operator_id' => $operatorId,
                    'tenant_id' => null,
                    'period' => NotifyTime::toMask($data['schedule']['period']),
                    'at_time' => $data['schedule']['at_time'],
                    'platform' => implode(',', $type->orderChannels($data['schedule']['platform'] ?? [])),
                    'is_active' => false,
                ]);
            }

            return $type;
        });
    }

    /** @return array<int, string> به ترتیب ثابت کانال‌ها */
    private function channels(array $chosen): array
    {
        return array_values(array_intersect(NotifySchedule::CHANNELS, $chosen));
    }

    private function data(NotifyType $type): array
    {
        $type->load(['params', 'defaultSchedule', 'assignments']);

        return [
            'id' => $type->id,
            'type' => $type->type,
            'title' => $type->title,
            'channels' => $type->channelList(),
            'operator_group' => $type->operator_group,
            'operator_ids' => $type->assignments->pluck('operator_id')->map(fn ($id) => (int) $id)->all(),
            'is_active' => $type->is_active,
            'params' => $type->params->map(fn ($p) => ['type' => $p->type, 'key' => $p->key, 'value' => $p->typed()])->all(),
            'schedule' => $this->scheduleData($type->defaultSchedule, $type),
        ];
    }
}
