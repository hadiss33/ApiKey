<?php

namespace App\Services\Mcp\Http;

use App\Facades\ApiResponse;
use App\Services\Mcp\TokenService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/** توکن‌های خود اپراتور؛ فقط با نشست تعاملی (نه کلید API و نه خود توکن MCP). */
class TokenController extends Controller
{
    public function __construct(private readonly TokenService $tokens) {}

    public function index(Request $request): Response
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $tokens = $this->tokens->owned(...$this->owner($request));

        if ($this->isAdmin($request)) {
            $tokens = $tokens->concat($this->tokens->owned($this->owner($request)[0], TokenService::PUBLIC_OPERATOR));
        }

        return ApiResponse::items(McpTokenResource::collection($tokens)->resolve($request));
    }

    public function store(StoreTokenRequest $request): Response
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        if (! $this->tokens->activeMember(...$this->owner($request))) {
            return ApiResponse::error(403, __('mcp.not_branch_member'));
        }

        [$tenant, $operator] = $this->owner($request);
        $public = (bool) $request->validated('public', false);

        // توکن عمومی را فقط مدیر همان شعبه می‌سازد و هرگز اجازه‌ی تغییر ندارد
        if ($public && ! $this->isAdmin($request)) {
            return ApiResponse::error(403, __('mcp.admin_required'));
        }

        $created = $public
            ? $this->tokens->create($tenant, TokenService::PUBLIC_OPERATOR, $request->validated('name'), false)
            : $this->tokens->create($tenant, $operator, $request->validated('name'), (bool) $request->validated('can_write', false));

        if (! $created) {
            return ApiResponse::error(422, __('mcp.token_limit'));
        }

        [$token, $plain] = $created;

        return ApiResponse::payload((new McpTokenResource($token))->resolve($request) + ['token' => $plain], [], 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        if ($denied = $this->denied($request)) {
            return $denied;
        }

        $revoked = $this->tokens->revoke($id, ...$this->owner($request))
            || ($this->isAdmin($request) && $this->tokens->revoke($id, $this->owner($request)[0], TokenService::PUBLIC_OPERATOR));

        return $revoked
            ? ApiResponse::empty()
            : ApiResponse::error(404, __('mcp.token_not_found'));
    }

    private function denied(Request $request): ?Response
    {
        return $request->attributes->has('api_key') ? ApiResponse::error(403, __('mcp.session_required')) : null;
    }

    private function isAdmin(Request $request): bool
    {
        return (int) ($request->attributes->get('operator')->is_admin ?? 0) === 1
            && $this->tokens->activeMember(...$this->owner($request)) !== null;
    }

    /** @return array{0: int, 1: int} */
    private function owner(Request $request): array
    {
        return [(int) $request->attributes->get('branch'), (int) $request->attributes->get('operator')->id];
    }
}
