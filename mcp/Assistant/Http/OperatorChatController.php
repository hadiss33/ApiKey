<?php

namespace App\Services\Mcp\Assistant\Http;

use App\Facades\ApiResponse;
use App\Services\Mcp\Assistant\AssistantException;
use App\Services\Mcp\Assistant\AssistantService;
use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\TokenService;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/** دستیار اپراتور پنل؛ هویت از JWT، ابزارها مطابق دسترسی همان اپراتور. */
class OperatorChatController extends Controller
{
    public function __construct(
        private readonly AssistantService $assistant,
        private readonly TokenService $tokens,
    ) {}

    public function __invoke(ChatRequest $request): Response
    {
        if (! config('mcp.assistant.enabled')) {
            return ApiResponse::error(404, __('assistant.disabled'));
        }

        if ($request->attributes->has('api_key')) {
            return ApiResponse::error(403, __('mcp.session_required'));
        }

        $branch = (int) $request->attributes->get('branch');
        $operator = $this->tokens->activeMember($branch, (int) $request->attributes->get('operator')->id);

        if (! $operator) {
            return ApiResponse::error(403, __('mcp.not_branch_member'));
        }

        $messages = array_values(array_map(
            fn(array $m) => ['role' => $m['role'], 'content' => $m['content']],
            $request->validated('messages')
        ));

        if (end($messages)['role'] !== 'user') {
            return ApiResponse::error(422, __('assistant.last_message_must_be_user'));
        }

        try {
            $answer = $this->assistant->answer($messages, new McpIdentity(0, $branch, $operator, false), $request);
        } catch (AssistantException $e) {
            return ApiResponse::error($e->getCode(), __($e->getMessage()));
        }

        return ApiResponse::payload((new AssistantReplyResource($answer))->resolve($request));
    }
}
