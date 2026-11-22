<?php

namespace App\Services\Cartable\Presentation\Controllers;

use App\Services\Cartable\Application\WorkflowService;
use App\Services\Cartable\Domain\Workflow;
use App\Services\Cartable\Presentation\Requests\StepRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** گردش نامه (تایید/رد، بازگشت) و مراحل نامه */
class WorkflowController extends CartableController
{
    public function __construct(private readonly WorkflowService $workflow) {}

    public function process(StepRequest $request, int $id): JsonResponse
    {
        return $this->guard(function () use ($request, $id) {
            $action = (int) $request->validated('action');
            $letter = $this->workflow->process($this->actor($request), $id, $action, $request->validated('description'));

            $message = match (true) {
                $action === Workflow::REJECT => 'cartable.workflow.rejected_done',
                $letter->status === Workflow::DONE => 'cartable.workflow.finished',
                default => 'cartable.workflow.moved_next',
            };

            return $this->payload($this->letter($letter), $message);
        });
    }

    public function returnTo(StepRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->letter($this->workflow->returnTo($this->actor($request), $id, (int) $request->validated('target_order'), $request->validated('description'))),
            'cartable.workflow.returned',
        ));
    }

    public function index(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            [$start, $length] = $this->window($request);
            $letterId = $request->query('letter_id');

            return $this->page(
                $this->workflow->steps($this->actor($request), is_numeric($letterId) ? (int) $letterId : null, $start, $length),
                fn ($rows) => $this->steps($rows),
            );
        });
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->steps([$this->workflow->step($this->actor($request), $id)])[0]));
    }

    public function store(StepRequest $request): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->steps([$this->workflow->addStep($this->actor($request), $request->validated())])[0],
            'cartable.step.created',
            201,
        ));
    }

    public function update(StepRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->steps([$this->workflow->updateStep($this->actor($request), $id, $request->validated())])[0],
            'cartable.step.updated',
        ));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->steps([$this->workflow->deleteStep($this->actor($request), $id)])[0],
            'cartable.step.deleted',
        ));
    }
}
