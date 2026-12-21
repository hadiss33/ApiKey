<?php

namespace App\Services\Notify\Http\Requests;

use App\Facades\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** خطای اعتبارسنجی با قالب error و HTTP 422 (هندلر کلی پروژه ValidationException را ۵۰۰ می‌کند). */
abstract class NotifyRequest extends FormRequest
{
    public const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(ApiResponse::error(422, __('notify.error.input_invalid'), 4220, [], ['fields' => $validator->errors()->toArray()]));
    }
}
