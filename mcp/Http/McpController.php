<?php

namespace App\Services\Mcp\Http;

use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\McpServer;
use App\Services\Mcp\TokenService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * نقطه‌ی ورود /mcp. پاسخ‌ها قالب JSON-RPC دارند (قرارداد پروتکل)، نه items/payload/error/empty.
 */
class McpController extends Controller
{
    public function __construct(private readonly McpServer $server, private readonly TokenService $tokens) {}

    public function __invoke(Request $request): Response
    {
        if (! config('mcp.enabled')) {
            return $this->send(404, ['error' => __('mcp.disabled')]);
        }

        // فقط سرور به سرور؛ صفحه‌ی مرورگر این‌جا کاری ندارد (DNS rebinding)
        if ($request->headers->has('Origin')) {
            return $this->send(403, ['error' => __('mcp.browser_not_allowed')]);
        }

        if (! $request->isMethod('POST')) {
            return $this->send(405, ['error' => __('mcp.use_post')], ['Allow' => 'POST']);
        }

        $who = $this->tokens->authenticate((string) $request->bearerToken());

        if (! $who instanceof McpIdentity) {
            // فقط تلاش‌های نامعتبر محدود می‌شوند تا پشت CDN توکن معتبر مسدود نشود
            $key = 'mcp:bad:' . $request->ip();
            RateLimiter::hit($key, 600);

            return RateLimiter::attempts($key) > (int) config('mcp.bad_token_per_10_minutes')
                ? $this->send(429, ['error' => __('mcp.too_many_requests')], ['Retry-After' => '600'])
                : $this->send(401, ['error' => __('mcp.invalid_token')], ['WWW-Authenticate' => 'Bearer']);
        }

        $key = 'mcp:token:' . $who->tokenId;

        if (RateLimiter::tooManyAttempts($key, (int) config('mcp.requests_per_minute'))) {
            return $this->send(429, ['error' => __('mcp.too_many_requests')], ['Retry-After' => '60']);
        }

        RateLimiter::hit($key, 60);

        $body = $request->getContent();

        if (strlen($body) > (int) config('mcp.max_body_bytes')) {
            return $this->send(413, ['error' => __('mcp.body_too_large')]);
        }

        $message = json_decode($body, true);

        if ($message === null) {
            return $this->send(400, $this->server->error(null, -32700, 'Parse error'));
        }

        $answer = $this->server->handle($message, $who, $request);

        return $answer === null ? response()->noContent(202) : $this->send(200, $answer);
    }

    private function send(int $status, array $body, array $headers = []): Response
    {
        return response()->json($body, $status, $headers + ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }
}
