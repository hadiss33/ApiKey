<?php

namespace App\Services\Cartable\Presentation\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * پایه‌ی Requestهای کارتابل: قوانین بر اساس نام روت (cartable.*) انتخاب می‌شوند تا هر گروه یک فایل باشد.
 * دسترسی و وجود رکوردها در سرویس‌ها بررسی می‌شود. خطای اعتبارسنجی ۴۲۲ با قالب error
 * (هندلر کلی پروژه ValidationException را ۵۰۰ می‌کند).
 */
abstract class CartableRequest extends FormRequest
{
    /** @return array<string, mixed> */
    abstract protected function rulesFor(string $route): array;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->rulesFor((string) $this->route()?->getName());
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'error' => [
                'code' => 4220,
                'message' => __('cartable.invalid_input'),
                'fields' => $validator->errors()->toArray(),
            ],
            'meta' => ['timestamp' => time()],
        ], 422));
    }
}
