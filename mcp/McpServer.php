<?php

namespace App\Services\Mcp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** JSON-RPC 2.0 روی Streamable HTTP بدون session: هر POST یک پاسخ JSON. */
class McpServer
{
    private const VERSIONS = ['2025-06-18', '2025-03-26'];

    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly ArgumentValidator $arguments,
        private readonly RouteExecutor $executor,
        private readonly ResponseFilter $filter,
        private readonly OwnReferenceGuard $guard,
    ) {}

    /** @return array|null  null = اعلان (notification) و پاسخی ندارد */
    public function handle(mixed $message, McpIdentity $who, Request $request): ?array
    {
        if (! is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return $this->error(null, -32600, 'Invalid Request');
        }

        if (! array_key_exists('id', $message)) {
            return null;
        }

        $id = $message['id'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::VERSIONS, true) ? $params['protocolVersion'] : self::VERSIONS[0],
                'capabilities' => ['tools' => new \stdClass()],
                'serverInfo' => ['name' => 'erp-tools', 'version' => '1.0.0'],
            ]),
            'ping' => $this->result($id, new \stdClass()),
            'tools/list' => $this->result($id, ['tools' => $this->listTools($who)]),
            'tools/call' => $this->callTool($id, $params, $who, $request),
            default => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function listTools(McpIdentity $who): array
    {
        return array_values(array_map(fn (array $tool) => [
            'name' => $tool['name'],
            'title' => $tool['title'],
            'description' => $tool['description'],
            'inputSchema' => $this->tools->inputSchema($tool),
            'annotations' => ['readOnlyHint' => ! $tool['write'], 'destructiveHint' => $tool['write']],
        ], $this->tools->forIdentity($who)));
    }

    private function callTool(mixed $id, array $params, McpIdentity $who, Request $request): array
    {
        $name = $params['name'] ?? null;
        $tool = is_string($name) ? ($this->tools->forIdentity($who)[$name] ?? null) : null;

        if (! $tool) {
            return $this->error($id, -32602, 'Unknown tool');
        }

        $started = microtime(true);
        $ok = true;

        try {
            $args = $this->arguments->validate($tool['params'], is_array($params['arguments'] ?? null) ? $params['arguments'] : []);
            if ($tool['handler']) {
                $text = $this->toText(app($tool['handler'])->handle($args, $who));
            } else {
                $data = $this->executor->run($tool, $args, $who, $request);
                if ($tool['own_references']) {
                    $data = $this->guard->apply($data, $tool['own_references'], $who);
                }

                $text = $this->toText($this->filter->filter($data, $this->tools->fields($tool, $who), (int) config('mcp.max_items')));
            }
        } catch (McpToolException $e) {
            $ok = false;
            $text = mb_substr($e->getMessage(), 0, 500);
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
            $text = 'the tool failed';
        }

        // آرگومان‌ها عمداً ثبت نمی‌شوند (ممکن است داده‌ی مشتری باشند)
        Log::info('MCP tool call', [
            'token_id' => $who->tokenId,
            'operator_id' => $who->operator->id,
            'branch' => $who->tenantId,
            'tool' => $tool['name'],
            'ok' => $ok,
            'ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return $this->result($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => ! $ok]);
    }

    private function toText(mixed $data): string
    {
        $text = (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $max = (int) config('mcp.max_result_chars');

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) . ' …(truncated: narrow the request)' : $text;
    }

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    public function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
