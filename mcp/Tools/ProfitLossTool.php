<?php

namespace App\Services\Mcp\Tools;

use App\Http\Controllers\Api\Panel\V2\TradeController;
use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\McpToolException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Morilog\Jalali\Jalalian;

/**
 * سود و زیان کل شعبه، با همان محاسبه‌ی گزارش پنل (trade/cost-benefit) تا عددها یکی باشند.
 * دسترسی در McpTools محدود است: فقط مدیر دارای «مشاهده سود و زیان».
 */
class ProfitLossTool implements ToolHandler
{
    /** محاسبه‌ی پنل رفرنس‌به‌رفرنس است؛ بازه‌ی بزرگ از مهلت دستیار بیشتر می‌شود */
    private const MAX_DAYS = 31;

    private const MAX_ROWS = 15;

    public function __construct(private readonly BranchContext $context) {}

    public function handle(array $args, McpIdentity $who): array
    {
        $from = Carbon::createFromFormat('Y-m-d', $args['from'])->startOfDay();
        $to = Carbon::createFromFormat('Y-m-d', $args['to'])->startOfDay();

        if ($to->lt($from) || $from->diffInDays($to) >= self::MAX_DAYS) {
            throw new McpToolException('the period must be 1 to ' . self::MAX_DAYS . ' days');
        }

        $group = $args['group_by'] ?? 'operator';

        $input = ['json' => json_encode([
            'from' => Jalalian::fromCarbon($from)->format('Y-m-d'),
            'to' => Jalalian::fromCarbon($to)->format('Y-m-d'),
            'action' => $group,
        ])];

        $report = $this->context->run(
            $who,
            $input,
            fn (Request $request) => $this->report($request),
            ['group' => 'base', 'operator' => $who->operator],
        );

        $rows = array_map(fn (array $row) => [
            'title' => $row['Title'] ?? null,
            'references' => $row['Financial']['CountReferences'],
            'passengers' => $row['Financial']['TotalPassenger'],
            'sale' => $row['Financial']['TotalSale'],
            'buy' => $row['Financial']['TotalBuy'],
            'profit' => $row['Financial']['TotalProfit'],
        ], array_slice($report['data'][$group] ?? [], 0, self::MAX_ROWS));

        $total = $report['total'][$group] ?? [];

        return [
            'price_unit' => 'rial',
            'from' => $args['from'],
            'to' => $args['to'],
            'total' => [
                'references' => $total['References'] ?? 0,
                'passengers' => $total['Passenger'] ?? 0,
                'sale' => $total['Sale'] ?? 0,
                'buy' => $total['Buy'] ?? 0,
                'profit' => $total['Profit'] ?? 0,
            ],
            'group_by' => $group,
            'rows' => $rows,
        ];
    }

    /** جدا شده تا تست بتواند گزارش سنگین پنل را جایگزین کند */
    protected function report(Request $request): array
    {
        return app(TradeController::class)->costBenefit($request);
    }
}
