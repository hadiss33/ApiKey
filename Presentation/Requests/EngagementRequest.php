<?php

namespace App\Services\Cartable\Presentation\Requests;

/** امتیاز نامه و بلاک اسپم */
class EngagementRequest extends CartableRequest
{
    protected function rulesFor(string $route): array
    {
        return match ($route) {
            'cartable.letters.feedback' => [
                'score' => ['required', 'integer', 'between:0,5'],
            ],
            'cartable.spam_blocks.store' => [
                'origin_id' => ['required', 'integer', 'min:1'],
                'destination_id' => ['required', 'integer', 'min:1'],
                'reason' => ['nullable', 'string', 'max:500'],
                'status' => ['nullable', 'boolean'],
            ],
            'cartable.spam_blocks.update' => [
                'origin_id' => ['sometimes', 'integer', 'min:1'],
                'destination_id' => ['sometimes', 'integer', 'min:1'],
                'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
                'status' => ['sometimes', 'boolean'],
            ],
            default => [],
        };
    }
}
