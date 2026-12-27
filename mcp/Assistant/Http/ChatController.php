<?php

namespace App\Services\Mcp\Assistant\Http;

use App\Facades\ApiResponse;
use App\Services\Mcp\Assistant\AssistantException;
use App\Services\Mcp\Assistant\AssistantService;
use App\Services\Mcp\McpIdentity;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/** دستیار سفر سایت. بدون ورود؛ شعبه از دامنه (DomainAccess)، قیمت‌ها همان قیمت عمومی سایت. */
class ChatController extends Controller
{
    public function __construct(private readonly AssistantService $assistant) {}

    public function __invoke(ChatRequest $request): Response
    {
        if (! config('mcp.assistant.enabled')) {
            return ApiResponse::error(404, __('assistant.disabled'));
        }

        $messages = array_values(array_map(
            fn(array $m) => ['role' => $m['role'], 'content' => $m['content']],
            $request->validated('messages')
        ));

        if (end($messages)['role'] !== 'user') {
            return ApiResponse::error(422, __('assistant.last_message_must_be_user'));
        }

        try {
            $who = McpIdentity::guest((int) $request->attributes->get('branch'));
            $answer = $this->assistant->answer($messages, $who, $request);
        } catch (AssistantException $e) {
            return ApiResponse::error($e->getCode(), __($e->getMessage()));
        }

        return ApiResponse::payload((new AssistantReplyResource($answer))->resolve($request));
    }
}
