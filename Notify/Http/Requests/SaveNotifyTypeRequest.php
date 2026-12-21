<?php

namespace App\Services\Notify\Http\Requests;

use App\Services\Notify\Models\NotifyParam;
use App\Services\Notify\Models\NotifySchedule;
use App\Services\Notify\NotifyReports;
use App\Services\Notify\NotifyTime;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveNotifyTypeRequest extends NotifyRequest
{
    public function rules(): array
    {
        $allowed = NotifyReports::params($this->reportName());

        $rules = [
            // فقط نام متدهای نوشته‌شده در NotifyReports
            'type' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if (! NotifyReports::exists((string) $value)) {
                    $fail(__('notify.error.function_invalid', ['names' => implode(', ', array_keys(NotifyReports::FUNCTIONS))]));
                }
            }],
            'title' => ['required', 'string', 'max:128'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['distinct', Rule::in(NotifySchedule::CHANNELS)],
            'operator_group' => ['nullable', 'string', 'max:64'],
            'is_active' => ['sometimes', 'boolean'],
            'operator_ids' => ['sometimes', 'array', 'max:200'],
            'operator_ids.*' => ['integer', 'distinct', Rule::exists('operators', 'id')],
            'params' => ['sometimes', 'array'],
            'params.*.type' => ['required', Rule::in(NotifyParam::TYPES)],
            'params.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys($allowed))],
            'params.*.value' => ['present', 'max:191'],
            'schedule' => ['required', 'array'],
            'schedule.period' => ['required', 'array', 'min:1'],
            'schedule.period.*' => [Rule::in(NotifyTime::DAYS)],
            'schedule.at_time' => ['required', 'string', self::TIME],
            'schedule.platform' => ['sometimes', 'array'],
            'schedule.platform.*' => ['distinct'],
        ];

        // نوع و بازه‌ی هر پارامتر باید با تعریف همان گزارش بخواند
        foreach ((array) $this->input('params', []) as $index => $param) {
            $key = is_array($param) && is_string($param['key'] ?? null) ? $param['key'] : '';

            if ($definition = $allowed[$key] ?? null) {
                $rules["params.{$index}.type"] = ['required', Rule::in([$definition['type']])];
                $rules["params.{$index}.value"] = ['required', $definition['type'], "min:{$definition['min']}", "max:{$definition['max']}"];
            }
        }

        return $rules;
    }

    /** ورودی‌های اجباری گزارش باید داده شده باشند و کانال پیش‌فرض اپراتور از کانال‌های مجاز بیرون نباشد */
    public function after(): array
    {
        return [function (Validator $validator) {
            $required = array_keys(array_filter(NotifyReports::params($this->reportName()), fn (array $param) => $param['required']));
            $given = array_column(array_filter((array) $this->input('params', []), 'is_array'), 'key');

            if ($missing = array_diff($required, $given)) {
                $validator->errors()->add('params', __('notify.error.params_missing', ['keys' => implode(', ', $missing)]));
            }

            if (array_diff((array) $this->input('schedule.platform', []), (array) $this->input('channels', []))) {
                $validator->errors()->add('schedule.platform', __('notify.error.channel_not_allowed', ['channels' => implode(', ', (array) $this->input('channels', []))]));
            }
        }];
    }

    private function reportName(): string
    {
        $name = $this->input('type');

        return is_string($name) ? $name : '';
    }
}
