<?php

namespace App\Services\Notify;

use App\Http\Controllers\Api\Panel\V2\Official\Notification\NotificationsController;
use App\Services\References\ReferenceReportService;
use Morilog\Jalali\Jalalian;
use RuntimeException;

/**
 * همه‌ی گزارش‌های قابل زمان‌بندی اینجا نوشته می‌شوند. notify_type.type = نام یکی از متدهای این کلاس؛
 * فقط نام‌های FUNCTIONS قابل اجراست (هیچ تابع دیگری از پروژه از طریق ورودی اجرا نمی‌شود).
 * متن پیام از جدول notification_templates می‌آید (کانال sms؛ قالب شعبه، وگرنه قالب عمومی).
 */
class NotifyReports
{
    /** نام متد ← ورودی‌هایی که مدیر مقدارشان را می‌دهد */
    public const FUNCTIONS = [
        'referenceReport' => [
            'days' => ['type' => 'integer', 'required' => true, 'min' => 1, 'max' => 60],
        ],
    ];

    /** حداکثر تعداد خط در یک پیام */
    public const MAX_LINES = 30;

    /**
     * قالب‌ها (متغیرها):
     *   REFERENCE_EVENT: count, days, from, to, list, more
     *   REFERENCE_LINE_EVENT: serial, leader, date, service, debt
     */
    public const REFERENCE_EVENT = 'notify_reference_report';

    public const REFERENCE_LINE_EVENT = 'notify_reference_report_line';

    public function __construct(private readonly ReferenceReportService $references) {}

    public static function exists(string $name): bool
    {
        return isset(self::FUNCTIONS[$name]) && method_exists(self::class, $name);
    }

    /** @return array<string, array{type: string, required: bool, min: int, max: int}> */
    public static function params(string $name): array
    {
        return self::FUNCTIONS[$name] ?? [];
    }

    /** @return array<int, array{type: string, params: array<int, array<string, mixed>>}> */
    public static function catalog(): array
    {
        $catalog = [];

        foreach (self::FUNCTIONS as $name => $params) {
            $catalog[] = [
                'type' => $name,
                'params' => array_map(fn (string $key, array $param) => ['key' => $key] + $param, array_keys($params), $params),
            ];
        }

        return $catalog;
    }

    /**
     * null = چیزی برای ارسال نیست.
     *
     * @param  array<string, mixed>  $params
     */
    public static function run(string $name, array $params, int $operatorId, int $tenant): ?string
    {
        if (! self::exists($name)) {
            throw new RuntimeException("Unknown notify report: {$name}");
        }

        return app(self::class)->{$name}($tenant, $operatorId, $params);
    }

    /** رفرنس‌هایی که خدمتشان تا N روز آینده شروع می‌شود؛ فقط رفرنس‌های ثبت‌شده‌ی خود اپراتور (حتی برای مدیر). */
    public function referenceReport(int $tenant, int $operatorId, array $params): ?string
    {
        $days = (int) ($params['days'] ?? 0);
        $report = $this->references->report($tenant, $days, 1, self::MAX_LINES, $operatorId);

        if ($report['total'] === 0) {
            return null;
        }

        $templates = $this->templates([self::REFERENCE_EVENT, self::REFERENCE_LINE_EVENT], $tenant);

        $lines = $report['rows']->map(fn (array $row) => NotificationsController::renderTemplate($templates[self::REFERENCE_LINE_EVENT], [
            'serial' => $row['reference']->serial + 10_000,
            'leader' => $this->leader($row['reference']->passenger),
            'date' => Jalalian::fromCarbon(\Carbon\Carbon::parse($row['start']))->format('Y/m/d'),
            'service' => __('reference.report.type.' . $this->serviceType($row)),
            'debt' => $row['debt'] === null ? '-' : number_format($row['debt']),
        ]))->all();

        $more = $report['total'] - count($lines);

        return NotificationsController::renderTemplate($templates[self::REFERENCE_EVENT], [
            'count' => $report['total'],
            'days' => $days,
            'from' => $report['from'],
            'to' => $report['to'],
            'list' => implode("\n", $lines),
            'more' => $more > 0 ? __('notify.more', ['count' => $more]) : '',
        ]);
    }

    /** @return array<string, \App\Models\Official\Notification\NotificationTemplate> */
    private function templates(array $codes, int $tenant): array
    {
        $templates = NotificationsController::getTemplates($codes, 'sms', $tenant);

        foreach ($codes as $code) {
            if (! isset($templates[$code])) {
                throw new RuntimeException(__('notification.template.not_found') . " [{$code}] branch {$tenant}");
            }
        }

        return $templates;
    }

    private function serviceType(array $row): string
    {
        return match (true) {
            $row['has_hotel'] && $row['has_flight'] => 'mixed',
            $row['has_hotel'] => 'hotel',
            default => 'aircraft',
        };
    }

    private function leader(?object $passenger): string
    {
        return $passenger
            ? trim(($passenger->first_name_fa ?: $passenger->first_name) . ' ' . ($passenger->last_name_fa ?: $passenger->last_name))
            : '-';
    }
}
