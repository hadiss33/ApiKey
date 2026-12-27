<?php

namespace App\Services\Mcp;

use App\Http\Middleware\AuthWithJWT;
use App\Http\Middleware\DomainAccess;
use App\Http\Middleware\IpTrust;
use App\Http\Middleware\RequestRateGuard;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * یک روت موجود پنل را داخل همین درخواست با هویت صاحب توکن اجرا می‌کند.
 *
 * فقط روتی اجرا می‌شود که authWithJwt دارد. چهار میدلور وابسته به مرورگر (نگهبان نرخ، دامنه، IP، JWT) جای خود را
 * به احراز هویت توکن MCP می‌دهند؛ بقیه‌ی میدلورهای روت (operator.branch، core، ...) همان‌طور اجرا می‌شوند.
 */
class RouteExecutor
{
    private const REPLACED = [RequestRateGuard::class, DomainAccess::class, IpTrust::class, AuthWithJWT::class];

    public function __construct(private readonly Router $router) {}

    /** @return mixed بدنه‌ی JSON پاسخ روت */
    public function run(array $tool, array $args, McpIdentity $who, Request $outer): mixed
    {
        [$uri, $input] = $this->split($tool, $args, $who);
        $request = $this->makeRequest($tool['method'], $uri, $input, $outer);

        // clone: کنترلر و پارامترهای این اجرا روی روت مشترک نمی‌ماند
        $route = clone $this->router->getRoutes()->match($request);

        if (trim($route->uri(), '/') !== $tool['route']) {
            throw new McpToolException('this tool is not available');
        }

        $route->flushController();
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->attributes->add([
            'branch' => $who->tenantId,
            'office' => $who->tenantId,
            'group' => 'base',
            'level' => $who->operator->level ?? 1,
            'operator' => $who->operator,
        ]);

        $previous = app('request');
        $this->useRequest($request);

        try {
            $middleware = $this->router->gatherRouteMiddleware($route);
            $class = fn (string $m) => explode(':', $m, 2)[0];

            if (! in_array(AuthWithJWT::class, array_map($class, $middleware), true)) {
                throw new McpToolException('this tool is not available');
            }

            $response = (new Pipeline(app()))
                ->send($request)
                ->through(array_values(array_filter($middleware, fn ($m) => ! in_array($class($m), self::REPLACED, true))))
                ->then(fn ($r) => $this->router->prepareResponse($r, $route->run()));
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
        } catch (ValidationException $e) {
            throw new McpToolException('invalid input: ' . implode(' ', $e->validator->errors()->all()));
        } catch (HttpExceptionInterface $e) {
            throw new McpToolException('the request was refused (' . $e->getStatusCode() . ')');
        } finally {
            $this->useRequest($previous);
        }

        if (! $response instanceof JsonResponse) {
            throw new McpToolException('this tool returned no readable data');
        }

        $data = json_decode($response->getContent(), true);
        $status = $response->getStatusCode();

        if ($status >= 400) {
            $message = $status < 500 ? data_get($data, 'error.message') : null;

            throw new McpToolException(is_string($message) ? $message : "the request failed ({$status})");
        }

        return $data;
    }

    /**
     * پارامترهای مسیر داخل URI، بقیه ورودی درخواست. ترتیب غلبه: defaults < ورودی مدل < fixed.
     * کلید نقطه‌دار (search.from) آرایه‌ی تو در تو می‌سازد؛ 'as' نام آرگومان مدل را به آن نگاشت می‌کند.
     * «@operator» و «@branch» با شناسه‌ی صاحب توکن پر می‌شوند.
     */
    private function split(array $tool, array $args, McpIdentity $who): array
    {
        $input = [];

        foreach ($tool['defaults'] as $key => $value) {
            data_set($input, $key, $value);
        }

        foreach ($args as $name => $value) {
            data_set($input, $tool['params'][$name]['as'] ?? $name, $value);
        }

        foreach ($tool['fixed'] as $key => $value) {
            data_set($input, $key, match ($value) {
                '@operator' => (int) $who->operator->id,
                '@branch' => $who->tenantId,
                default => $value,
            });
        }

        $uri = preg_replace_callback('/\{(\w+)(\?)?\}/', function (array $m) use (&$input) {
            $value = $input[$m[1]] ?? null;
            unset($input[$m[1]]);

            if ($value === null) {
                if (($m[2] ?? '') === '?') {
                    return '';
                }

                throw new McpToolException("missing argument: {$m[1]}");
            }

            if (! preg_match('/^[A-Za-z0-9_-]+$/', (string) $value)) {
                throw new McpToolException("argument {$m[1]} has invalid characters");
            }

            return (string) $value;
        }, $tool['route']);

        return [rtrim($uri, '/'), $input];
    }

    private function makeRequest(string $method, string $uri, array $input, Request $outer): Request
    {
        $server = [
            'REMOTE_ADDR' => $outer->server('REMOTE_ADDR'),
            'HTTP_HOST' => $outer->getHttpHost(),
            'HTTPS' => $outer->isSecure() ? 'on' : 'off',
            'HTTP_ACCEPT' => 'application/json',
        ];

        // هدر Authorization عمداً منتقل نمی‌شود
        if ($outer->headers->has('Domain')) {
            $server['HTTP_DOMAIN'] = $outer->header('Domain');
        }

        array_walk_recursive($input, fn (&$v) => $v = is_bool($v) ? (int) $v : $v);

        if ($method === 'GET') {
            return Request::create('/' . $uri, $method, $input, [], [], $server);
        }

        return Request::create('/' . $uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode($input ?: new \stdClass()));
    }

    /** request() و FormRequest باید درخواست داخلی را ببینند */
    private function useRequest(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }
}
