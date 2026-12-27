<?php

namespace App\Services\Mcp\Assistant\Http;

use App\Facades\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'messages' => ['required', 'array', 'min:1', 'max:12'],
            // نقش system از کلاینت پذیرفته نمی‌شود
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:1500'],
        ];
    }

    /** هندلر کلی پروژه ValidationException را ۵۰۰ می‌کند */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(ApiResponse::error(422, $validator->errors()->first()));
    }
}
