<?php

namespace App\Services\Cartable\Presentation\Requests;

use App\Services\Cartable\Domain\Workflow;

/** تایید/رد، بازگشت، و افزودن/ویرایش مرحله‌ی نامه */
class StepRequest extends CartableRequest
{
    protected function rulesFor(string $route): array
    {
        return match ($route) {
            'cartable.letters.process' => [
                'action' => ['required', 'integer', 'in:' . Workflow::APPROVE . ',' . Workflow::REJECT],
                'description' => ['nullable', 'string', 'max:1000'],
            ],
            'cartable.letters.return_to' => [
                'target_order' => ['required', 'integer', 'min:1'],
                'description' => ['nullable', 'string', 'max:1000'],
            ],
            'cartable.letter_steps.store' => [
                'letter_id' => ['required', 'integer', 'min:1'],
                'approved_by' => ['required', 'integer', 'min:1'],
                'step' => ['nullable', 'integer', 'min:1'],
                'category_step_id' => ['nullable', 'integer', 'min:1'],
                'description' => ['nullable', 'string', 'max:1000'],
                // فرانت قدیمی manual=1 می‌فرستد؛ مرحله‌ی افزوده همیشه دستی است
                'manual' => ['nullable', 'boolean'],
            ],
            'cartable.letter_steps.update' => [
                'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
                'approved_by' => ['sometimes', 'integer', 'min:1'],
            ],
            default => [],
        };
    }
}
