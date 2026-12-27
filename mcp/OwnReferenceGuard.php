<?php

namespace App\Services\Mcp;

use App\Models\Sales\Reference;

/**
 * آخرین سد: هر ردیف پاسخ با دیتابیس سنجیده می‌شود و فقط رفرنس همین شعبه و همین اپراتور می‌ماند،
 * مستقل از این‌که کنترلر چه فیلتری دارد یا ندارد. ردیف بدون شناسه حذف می‌شود.
 */
class OwnReferenceGuard
{
    /** @param array{list: string, id: string} $rule */
    public function apply(mixed $data, array $rule, McpIdentity $who): mixed
    {
        $rows = data_get($data, $rule['list']);

        if (! is_array($rows)) {
            throw new McpToolException('this tool returned no readable data');
        }

        $ids = array_filter(array_map(fn ($row) => (int) data_get($row, $rule['id']), $rows));

        $own = Reference::query()
            ->whereIn('id', $ids)
            ->where('branch', $who->tenantId)
            ->where('operator', $who->operator->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        data_set($data, $rule['list'], array_values(array_filter(
            $rows,
            fn ($row) => $own->has((int) data_get($row, $rule['id']))
        )));

        return $data;
    }
}
