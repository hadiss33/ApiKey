<?php

namespace App\Services\Cartable\Presentation\Requests;

use App\Services\Cartable\Domain\Workflow;

/** دسته‌ها، مراحل دسته و سازمان‌ها (ویرایش PUT و PATCH هر دو جزئی‌اند، مثل airplus) */
class DirectoryRequest extends CartableRequest
{
    protected function rulesFor(string $route): array
    {
        $receivers = 'in:' . implode(',', Workflow::RECEIVER_TYPES);

        return match ($route) {
            'cartable.categories.store' => [
                'title' => ['required', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:1000'],
                'is_executable' => ['nullable', 'boolean'],
            ],
            'cartable.categories.update' => [
                'title' => ['sometimes', 'required', 'string', 'max:100'],
                'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
                'is_executable' => ['sometimes', 'boolean'],
            ],
            'cartable.category_steps.store' => [
                'category_id' => ['required', 'integer', 'min:1'],
                'title_step' => ['required', 'string', 'max:100'],
                'order' => ['nullable', 'integer', 'min:1'],
                'receiver_type' => ['required', $receivers],
                'receiver_id' => ['required', 'integer', 'min:1'],
            ],
            'cartable.category_steps.update' => [
                'category_id' => ['sometimes', 'integer', 'min:1'],
                'title_step' => ['sometimes', 'required', 'string', 'max:100'],
                'order' => ['sometimes', 'integer', 'min:1'],
                'receiver_type' => ['sometimes', $receivers],
                'receiver_id' => ['sometimes', 'integer', 'min:1'],
            ],
            'cartable.organizations.store' => $this->organization(false),
            'cartable.organizations.update' => $this->organization(true),
            default => [],
        };
    }

    private function organization(bool $partial): array
    {
        return [
            'title' => [...($partial ? ['sometimes'] : []), 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'website' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'boolean'],
        ];
    }
}
