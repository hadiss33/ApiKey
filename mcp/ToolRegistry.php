<?php

namespace App\Services\Mcp;

use App\Lib\Helpers\Functions;
use App\Services\Mcp\Tools\ToolHandler;
use Illuminate\Support\Facades\Log;

/** متدهای McpTools را می‌سنجد و آماده می‌کند. تعریف ناقص یا ممنوع کنار گذاشته می‌شود (fail-closed). */
class ToolRegistry
{
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    private const TYPES = ['string', 'integer', 'number', 'boolean', 'date'];

    /** محدودیت IRNoti */
    private const MAX_TOOLS = 40;

    public function __construct(private readonly McpTools $catalog) {}

    /** روت‌هایی که داده‌ی رفرنس می‌دهند: تعریف own_references برایشان اجباری است */
    private const REFERENCE_ROUTES = ['api/v2/trade', 'api/v2/references', 'api/v2/reference'];

    /** همان دسترسی‌های پنل اپراتور (operators.access)، به شکل «بخش.مورد» */
    public function can(McpIdentity $who, string $permission): bool
    {
        [$goal, $subgoal] = explode('.', $permission, 2) + [1 => false];

        return Functions::getAccessUser($goal, $subgoal, $who->operator->access ?? null);
    }

    /** فیلدهای قابل‌برگشت برای همین اپراتور */
    public function fields(array $tool, McpIdentity $who): array
    {
        $fields = $tool['fields'];

        foreach ($tool['restricted_fields'] as $permission => $extra) {
            if ($this->can($who, $permission)) {
                $fields = array_merge($fields, $extra);
            }
        }

        return $fields;
    }

    /** @return array<string, array> ابزارهایی که این توکن می‌بیند */
    public function forIdentity(McpIdentity $who): array
    {
        return array_filter($this->all(), function (array $tool) use ($who) {
            // مهمان فقط متدهای صریحاً عمومی
            if ($who->isPublic() && ! $tool['public']) {
                return false;
            }

            if ($tool['write'] && ! ($who->canWrite && $this->catalog->allowWrite())) {
                return false;
            }

            if ($tool['access'] !== null && ! $this->can($who, $tool['access'])) {
                return false;
            }

            return ! $tool['admin_only'] || (int) ($who->operator->is_admin ?? 0) === 1;
        });
    }

    /** @return array<string, array> */
    public function all(): array
    {
        $tools = [];

        foreach ($this->catalog->all() as $name => $definition) {
            $error = $this->problem((string) $name, (array) $definition);

            if ($error !== null) {
                Log::warning('MCP tool skipped', ['tool' => $name, 'reason' => $error]);

                continue;
            }

            $method = strtoupper($definition['method'] ?? 'GET');

            $handler = $definition['handler'] ?? null;

            $tools[$name] = [
                'handler' => $handler,
                'public' => $handler !== null && ! empty($definition['public']),
                'name' => (string) $name,
                'title' => (string) ($definition['title'] ?? $name),
                'description' => (string) $definition['description'],
                'method' => $method,
                'route' => trim($definition['route'] ?? '', '/'),
                'params' => (array) ($definition['params'] ?? []),
                'fixed' => (array) ($definition['fixed'] ?? []),
                'defaults' => (array) ($definition['defaults'] ?? []),
                'access' => $definition['access'] ?? null,
                'restricted_fields' => (array) ($definition['restricted_fields'] ?? []),
                'own_references' => $definition['own_references'] ?? null,
                'fields' => array_values($definition['fields'] ?? []),
                // GET را می‌شود write اعلام کرد (بعضی روت‌های قدیمی با GET تغییر می‌دهند)، برعکسش نه
                'write' => $method !== 'GET' || ! empty($definition['write']),
                'admin_only' => ! empty($definition['admin_only']),
            ];
        }

        return array_slice($tools, 0, self::MAX_TOOLS, true);
    }

    public function inputSchema(array $tool): array
    {
        $properties = [];
        $required = [];

        foreach ($tool['params'] as $name => $param) {
            $type = $param['type'] ?? 'string';
            $property = ['type' => $type === 'date' ? 'string' : $type];

            if ($type === 'date') {
                $property['format'] = 'date';
            }

            if (isset($param['description'])) {
                $property['description'] = $param['description'];
            }

            if (isset($param['enum'])) {
                $property['enum'] = array_values($param['enum']);
            }

            $properties[$name] = $property;

            if (! empty($param['required'])) {
                $required[] = $name;
            }
        }

        return [
            'type' => 'object',
            'properties' => (object) $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    private function problem(string $name, array $tool): ?string
    {
        if (! preg_match('/^[a-z][a-z0-9_]{1,63}$/', $name)) {
            return 'invalid name';
        }

        if (empty($tool['description']) || mb_strlen($tool['description']) > 300) {
            return 'description is required (max 300 characters)';
        }

        foreach ((array) ($tool['params'] ?? []) as $param) {
            if (! in_array($param['type'] ?? 'string', self::TYPES, true)) {
                return 'invalid param type';
            }
        }

        // متد دارای handler: روت و فیلد ندارد؛ خروجی را خودش می‌سازد
        if (isset($tool['handler'])) {
            return is_subclass_of($tool['handler'], ToolHandler::class) ? null : 'invalid handler';
        }

        if (! empty($tool['public'])) {
            return 'a route tool cannot be public';
        }

        if (! in_array(strtoupper($tool['method'] ?? 'GET'), self::METHODS, true)) {
            return 'invalid method';
        }

        $route = trim((string) ($tool['route'] ?? ''), '/');

        if (! str_starts_with($route, 'api/')) {
            return 'route must start with api/';
        }

        foreach ($this->catalog->deny() as $prefix) {
            if (str_starts_with($route . '/', trim($prefix, '/') . '/')) {
                return 'route is denied';
            }
        }

        if (empty($tool['fields']) || ! is_array($tool['fields'])) {
            return 'fields allow-list is required';
        }

        foreach (self::REFERENCE_ROUTES as $prefix) {
            if (str_starts_with($route . '/', $prefix . '/') && empty($tool['own_references'])) {
                return 'own_references is required for reference routes';
            }
        }

        if (! empty($tool['own_references']) && ! isset($tool['own_references']['list'], $tool['own_references']['id'])) {
            return 'own_references needs list and id';
        }

        return null;
    }
}
