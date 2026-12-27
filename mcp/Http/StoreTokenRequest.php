<?php

namespace App\Services\Mcp\Http;

use App\Facades\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'can_write' => ['sometimes', 'boolean'],
            'public' => ['sometimes', 'boolean'],
        ];
    }

    /** هندلر کلی پروژه ValidationException را ۵۰۰ می‌کند */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(ApiResponse::error(422, $validator->errors()->first()));
    }
}
