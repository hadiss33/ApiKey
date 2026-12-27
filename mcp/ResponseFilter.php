<?php

namespace App\Services\Mcp;

/**
 * فقط فیلدهای فهرست‌شده از پاسخ روت بیرون می‌رود. «*» یعنی هر عضو آرایه.
 * برگ فقط مقدار ساده (یا فهرست مقدارهای ساده) می‌دهد؛ برای آبجکت تودرتو باید فیلدهایش نام برده شوند.
 */
class ResponseFilter
{
    public function filter(mixed $data, array $fields, int $maxItems): mixed
    {
        $tree = [];

        foreach ($fields as $path) {
            $node = &$tree;

            foreach (explode('.', $path) as $segment) {
                $node[$segment] ??= [];
                $node = &$node[$segment];
            }

            unset($node);
        }

        return $this->prune($data, $tree, $maxItems);
    }

    private function prune(mixed $data, array $tree, int $maxItems): mixed
    {
        if ($tree === []) {
            if (! is_array($data)) {
                return $data;
            }

            $scalars = array_is_list($data) && count(array_filter($data, 'is_array')) === 0;

            return $scalars ? array_slice($data, 0, $maxItems) : null;
        }

        if (! is_array($data)) {
            return null;
        }

        if (isset($tree['*'])) {
            return array_map(
                fn ($item) => $this->prune($item, $tree['*'], $maxItems),
                array_slice(array_values($data), 0, $maxItems)
            );
        }

        $out = [];

        foreach ($tree as $key => $child) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $this->prune($data[$key], $child, $maxItems);
            }
        }

        return $out;
    }
}
