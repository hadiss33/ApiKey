<?php

namespace App\Services\Notify;

use App\Services\Notification\Application\DTOs\NotificationMessage;
use App\Services\Notification\Application\Services\AlertNotificationService;
use App\Services\Notification\Application\Services\NotificationManager;
use App\Services\Notify\Models\NotifySchedule;
use App\Services\Notify\Models\NotifyType;
use Illuminate\Support\Facades\Log;
use Throwable;

/** اجرای یک زمان‌بندی: بررسی دسترسی ← ساخت متن ← ارسال به ترتیب کانال‌ها تا اولین موفق. */
class NotifySender
{
    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const EMPTY = 'empty';

    public const DENIED = 'denied';

    public function __construct(
        private readonly OperatorAccess $access,
        private readonly AlertNotificationService $alerts,
        private readonly NotificationManager $notifications,
    ) {}

    /** @return array{status: string, channel: ?string, attempts: array<int, array<string, mixed>>} */
    public function send(NotifySchedule $schedule): array
    {
        $type = $schedule->type()->with('params')->first();
        $operator = $schedule->operator_id ? $this->access->find($schedule->operator_id, (int) $schedule->tenant_id) : null;

        if (! $type || ! NotifyReports::exists($type->type) || ! $operator || ! ($operator->mobile || $operator->email) || ! NotifyType::query()->visibleTo((int) $operator->id, $operator->group)->whereKey($type->id)->exists()) {
            return $this->result(self::DENIED);
        }

        try {
            $text = NotifyReports::run($type->type, $type->paramValues(), (int) $operator->id, (int) $schedule->tenant_id);
        } catch (Throwable $e) {
            Log::warning('Notify: report function failed', ['schedule_id' => $schedule->id, 'error' => $e->getMessage()]);

            return $this->result(self::FAILED);
        }

        if ($text === null) {
            return $this->result(self::EMPTY);
        }

        $attempts = [];

        foreach ($this->runs($type->orderChannels($schedule->platform)) as $run) {
            [$channel, $rows] = $run === ['email']
                ? $this->viaEmail($operator, $type->title, $text, (int) $schedule->tenant_id)
                : $this->viaAlerts($operator, $text, (int) $schedule->tenant_id, $run);
            $attempts = array_merge($attempts, $rows);

            if ($channel) {
                return $this->result(self::SENT, $channel, $attempts);
            }
        }

        Log::warning('Notify: message not delivered', ['schedule_id' => $schedule->id, 'attempts' => $attempts]);

        return $this->result(self::FAILED, null, $attempts);
    }

    /** کانال‌های پشت‌سرهم غیر ایمیل یک گروه‌اند (ترتیب بین گروه‌ها حفظ می‌شود) @return array<int, array<int, string>> */
    private function runs(array $channels): array
    {
        $runs = [];

        foreach ($channels as $channel) {
            if ($channel === 'email') {
                $runs[] = ['email'];
            } elseif (($last = array_key_last($runs)) !== null && $runs[$last] !== ['email']) {
                $runs[$last][] = $channel;
            } else {
                $runs[] = [$channel];
            }
        }

        return $runs;
    }

    /** @return array{0: ?string, 1: array<int, array<string, mixed>>} کانال موفق (یا null) و نتیجه‌ی تلاش‌ها */
    private function viaAlerts(object $operator, string $text, int $tenant, array $channels): array
    {
        if (! $operator->mobile) {
            return [null, array_map(fn (string $c) => $this->attempt($c, 'skipped', 'no_mobile'), $channels)];
        }

        $sent = $this->alerts->send(new NotificationMessage(to: (string) $operator->mobile, body: $text, branch: $tenant), $channels);
        $rows = is_array($sent->result) ? ($sent->result['attempts'] ?? []) : [];

        return [$sent->status ? $sent->driver : null, $rows];
    }

    /** @return array{0: ?string, 1: array<int, array<string, mixed>>} */
    private function viaEmail(object $operator, string $title, string $text, int $tenant): array
    {
        $address = trim((string) $operator->email);

        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return [null, [$this->attempt('email', 'skipped', 'no_email')]];
        }

        try {
            $html = '<div dir="rtl" style="font-family:Tahoma,sans-serif;white-space:pre-line">' . e($text) . '</div>';
            $result = $this->notifications->sendEmail(
                new NotificationMessage(to: [$address], body: $html, branch: $tenant, subject: $title),
                'irnoti',
            );
        } catch (Throwable $e) {
            Log::warning('Notify: email failed', ['exception' => get_class($e), 'error' => preg_replace('#https?://\S+#i', '[url]', $e->getMessage())]);

            return [null, [$this->attempt('email', 'failed', 'send_failed')]];
        }

        return $result->status
            ? ['email', [$this->attempt('email', 'sent')]]
            : [null, [$this->attempt('email', 'failed', 'send_failed')]];
    }

    private function attempt(string $channel, string $status, ?string $reason = null): array
    {
        return ['channel' => $channel, 'status' => $status, 'reason' => $reason, 'message' => $reason ? __('notify.attempt.' . $reason) : null];
    }

    private function result(string $status, ?string $channel = null, array $attempts = []): array
    {
        return ['status' => $status, 'channel' => $channel, 'attempts' => $attempts];
    }
}
