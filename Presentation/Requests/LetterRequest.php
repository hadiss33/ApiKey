<?php

namespace App\Services\Cartable\Presentation\Requests;

use App\Services\Cartable\Domain\Workflow;

/** ثبت و ویرایش نامه (multipart؛ files یک فایل یا آرایه‌ای از فایل‌ها) */
class LetterRequest extends CartableRequest
{
    private const MIMES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,rar';

    protected function rulesFor(string $route): array
    {
        $receivers = 'in:' . implode(',', Workflow::RECEIVER_TYPES);

        $shared = [
            'destination_id' => ['nullable', 'max:500'],
            'ccs' => ['nullable', 'array', 'max:50'],
            'ccs.*.receiver_id' => ['required_with:ccs', 'integer', 'min:1'],
            'ccs.*.receiver_type' => ['nullable', $receivers],
            'ccs.*.type' => ['nullable', 'string', 'max:100'],
            'ccs.*.title' => ['nullable', 'string', 'max:255'],
        ] + $this->fileRules();

        return match ($route) {
            'cartable.letters.store' => $shared + [
                'subject' => ['required', 'string', 'max:200'],
                'body' => ['required', 'string', 'max:100000'],
                'category_id' => ['required', 'integer', 'min:1'],
                'origin_id' => ['nullable', 'integer', 'min:1'],
                // فرانت قدیمی می‌فرستد؛ نویسنده همیشه کاربر توکن است
                'requester_id' => ['nullable', 'integer'],
            ],
            'cartable.letters.update' => $shared + [
                'subject' => ['sometimes', 'required', 'string', 'max:200'],
                'body' => ['sometimes', 'required', 'string', 'max:100000'],
                'remove_files' => ['nullable', 'array'],
                'remove_files.*' => ['integer', 'min:1'],
            ],
            default => [],
        };
    }

    private function fileRules(): array
    {
        $file = ['file', 'max:10240', 'mimes:' . self::MIMES];

        return is_array($this->file('files'))
            ? ['files' => ['nullable', 'array', 'max:10'], 'files.*' => $file]
            : ['files' => array_merge(['nullable'], $file)];
    }
}
