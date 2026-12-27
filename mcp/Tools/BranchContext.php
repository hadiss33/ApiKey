<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\McpIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

/**
 * کدهای جستجو شعبه و گروه کاربر را از request() می‌خوانند؛ این‌جا درخواستی با شعبه‌ی توکن ساخته می‌شود.
 * برای همه (مهمان و اپراتور) گروه b2c سطح ۱، یعنی همان قیمت فروش سایت؛ قیمت خرید از این راه دیده نمی‌شود.
 * متد مدیریتی (سود و زیان) group و operator خودش را با $attributes می‌دهد.
 */
class BranchContext
{
    public function run(McpIdentity $who, array $input, \Closure $callback, array $attributes = []): mixed
    {
        $request = Request::create('/api/v2/mcp', 'GET', $input);
        // شعبه همیشه از توکن است و با $attributes عوض نمی‌شود
        $request->attributes->add(array_merge([
            'group' => 'b2c',
            'level' => 1,
        ], $attributes, [
            'branch' => $who->tenantId,
            'office' => $who->tenantId,
        ]));

        $previous = app('request');
        $this->use($request);

        try {
            return $callback($request);
        } finally {
            $this->use($previous);
        }
    }

    private function use(Request $request): void
    {
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');
    }
}
