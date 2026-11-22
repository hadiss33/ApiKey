<?php

namespace App\Services\Cartable\Presentation\Controllers;

use App\Services\Cartable\Application\EngagementService;
use App\Services\Cartable\Presentation\Requests\EngagementRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** امتیاز نامه و بلاک اسپم بین سازمان‌ها */
class EngagementController extends CartableController
{
    public function __construct(private readonly EngagementService $engagement) {}

    public function feedback(EngagementRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->item($this->engagement->feedback($this->actor($request), $id, (int) $request->validated('score'))),
            'cartable.feedback.saved',
        ));
    }

    public function index(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            [$start, $length] = $this->window($request);
            $destination = $request->query('destination_id');
            $status = $request->query('status');

            return $this->page(
                $this->engagement->spamBlocks(
                    $this->actor($request),
                    is_numeric($destination) ? (int) $destination : null,
                    $status === null || $status === '' ? null : filter_var($status, FILTER_VALIDATE_BOOLEAN),
                    $start,
                    $length,
                ),
                fn ($rows) => $this->itemList($rows),
            );
        });
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->engagement->spamBlock($this->actor($request), $id))));
    }

    public function store(EngagementRequest $request): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->engagement->createSpamBlock($this->actor($request), $request->validated())), 'cartable.saved', 201));
    }

    public function update(EngagementRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->engagement->updateSpamBlock($this->actor($request), $id, $request->validated())), 'cartable.saved'));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->engagement->deleteSpamBlock($this->actor($request), $id)), 'cartable.deleted'));
    }

    public function toggle(Request $request, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $id) {
            $block = $this->engagement->toggleSpamBlock($this->actor($request), $id);

            return $this->payload($this->item($block), $block->status ? 'cartable.spam.enabled' : 'cartable.spam.disabled');
        });
    }
}
