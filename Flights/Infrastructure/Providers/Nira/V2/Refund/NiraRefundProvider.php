<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Refund;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Penalty;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Pnr;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Ticket;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraError;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraAccount;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraBookingCommands;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraQueries;
use App\Services\Refund\Contracts\RefundProvider;

/**
 * استرداد نیرا طبق مستند NRS: ۱) آزاد کردن صندلی (CancelSeat) ۲) ثبت مالی (ETRefund).
 * جریمه بر اساس زمان آزاد شدن صندلی است. هیچ مرحله‌ای تکرار خودکار ندارد؛ اجرای دوباره از همان جایی که مانده ادامه می‌دهد.
 */
final class NiraRefundProvider implements RefundProvider
{
    public function __construct(private readonly NiraQueries $queries, private readonly NiraBookingCommands $commands)
    {
    }

    /** حساب‌های همان ایرلاین: اول شعبه‌ی خود، بعد حساب مرکزی (خرید ممکن است با حساب شعبه‌ی ۱ رفته باشد) */
    public function accounts(array $supplierIds, int $branch, ?string $airline = null): iterable
    {
        return ApplicationInterface::query()
            ->where('type', 'api')->where('service', 'nira')
            ->whereIn('branch', array_unique([$branch, 1]))
            ->orderByDesc('status')
            ->orderByRaw('branch = ? desc', [$branch])
            ->orderBy('id')
            ->get()
            ->filter(fn (ApplicationInterface $row) => $airline !== null && AccountRepository::iata($row) === strtoupper($airline))
            ->values();
    }

    public function quote(ApplicationInterface $account, string $pnr, string $ticket): array
    {
        $fail = fn (string $error, ?array $raw = null) => ['ok' => false, 'payable' => 0, 'payback' => 0, 'penalty' => 0,
            'percent' => 0, 'no_show' => false, 'error' => $error, 'raw' => $raw];

        $nira = NiraAccount::fromModel($account);
        if ($nira === null) {
            return $fail((string) __('nira.errors.invalid_account'));
        }

        try {
            $etr = $this->queries->ticket($nira, $ticket);
            if ($this->isRefunded($etr)) {
                return $fail((string) __('refund.nira_already_refunded'));
            }
            $pnr = $etr->pnr ?: $pnr;
            // برای صندلی آزادشده هم همین عدد درست است (مستند: بعد از کنسلی دو متد برابرند)
            $penalty = $this->queries->penalty($nira, $ticket, true);
            [$problem] = $this->inspect($this->queries->pnr($nira, $pnr), $ticket, $penalty->seatCancelled);
            if ($problem !== null) {
                return $fail((string) __($problem));
            }
        } catch (NiraException $e) {
            return $fail($e->getMessage());
        }

        if (! $this->adds($etr, $penalty)) {
            return $fail((string) __('refund.nira_amounts_mismatch'), ['ticket' => (array) $etr, 'penalty' => (array) $penalty]);
        }

        return [
            'ok' => true,
            'payable' => $etr->totalPrice,
            'payback' => $penalty->refundedAmount,
            'penalty' => $penalty->penalty,
            'percent' => $penalty->percent,
            'no_show' => false,
            'error' => null,
            'raw' => ['ticket' => (array) $etr, 'penalty' => (array) $penalty],
        ];
    }

    public function refund(ApplicationInterface $account, string $pnr, string $ticket, int $penalty, int $reason, ?string $remarks, ?array $file): array
    {
        $trail = [];
        $result = function (string $outcome, ?string $error = null, array $extra = []) use (&$trail) {
            return ['outcome' => $outcome, 'tracking' => null, 'error' => $error, 'raw' => $trail] + $extra;
        };

        if (! config('nira.refund.enabled')) {
            return $result('failed', (string) __('refund.nira_disabled'));
        }
        $nira = NiraAccount::fromModel($account);
        if ($nira === null) {
            return $result('failed', (string) __('nira.errors.invalid_account'));
        }
        $tap = function (string $body) use (&$trail) {
            $trail[] = mb_substr(mb_scrub($body, 'UTF-8'), 0, 2000);
        };
        $this->queries->tap($tap);
        $this->commands->tap($tap);

        // ─── بررسی (فقط خواندنی): هر خطایی این‌جا یعنی چیزی تغییر نکرده ───
        try {
            $etr = $this->queries->ticket($nira, $ticket);
            if ($this->isRefunded($etr)) {
                return $result('failed', (string) __('refund.nira_already_refunded'));
            }
            $pnr = $etr->pnr ?: $pnr;
            $now = $this->queries->penalty($nira, $ticket, true);
            if ($now->penalty !== $penalty) {
                return $result('failed', (string) __('refund.nira_penalty_changed', ['penalty' => number_format($now->penalty)]));
            }
            if (! $this->adds($etr, $now)) {
                return $result('failed', (string) __('refund.nira_amounts_mismatch'));
            }

            $record = $this->queries->pnr($nira, $pnr);
            [$problem, $seat] = $this->inspect($record, $ticket, $now->seatCancelled);
            if ($problem !== null) {
                return $result('failed', (string) __($problem));
            }
        } catch (NiraException $e) {
            return $result('failed', $e->getMessage());
        }

        // ─── آزاد کردن صندلی ───
        if ($seat !== null) {
            try {
                // مستند: کل PNR با CancelPNR، بعضی از مسافرها با CancelSeat (هر مسافر جدا)
                count($record->passengers) === 1
                    ? $this->commands->cancelPnr($nira, $pnr)
                    : $this->commands->cancelSeat($nira, $pnr, ...$seat);
            } catch (NiraException $e) {
                return $result($this->mayHaveHappened($e) ? 'unknown' : 'failed', $e->getMessage());
            }
        }

        // ─── ثبت مالی ───
        try {
            $final = $this->queries->penalty($nira, $ticket, false);
            if (! $this->adds($etr, $final)) {
                return $result('unknown', (string) __('refund.nira_seat_released', ['error' => (string) __('refund.nira_amounts_mismatch')]));
            }
        } catch (NiraException $e) {
            return $result('unknown', (string) __('refund.nira_seat_released', ['error' => $e->getMessage()]));
        }

        $error = null;
        try {
            $this->commands->refundTicket($nira, $ticket, $etr->fare, $final->ku(), $final->lp(), $final->penalty);
        } catch (NiraException $e) {
            $error = $e;
        }

        // «قطعی» فقط وقتی خود بلیط مسترد دیده شود، نه صرفاً با پاسخ موفق ETRefund
        $amounts = ['payback' => $final->refundedAmount, 'penalty' => $final->penalty];
        if ($this->verified($nira, $pnr, $ticket)) {
            return $result('confirmed', null, $amounts);
        }
        if ($error === null) {
            return ['outcome' => 'pending', 'tracking' => "{$pnr}:{$ticket}", 'error' => (string) __('refund.nira_unverified'), 'raw' => $trail] + $amounts;
        }

        // صندلی آزاد شده؛ «ناموفق» نیست تا اپراتور حتماً بررسی کند
        return $result('unknown', (string) __('refund.nira_seat_released', ['error' => $error->getMessage()]));
    }

    /** نیرا درخواست در انتظار ندارد؛ این‌جا فقط تأیید دوباره‌ی وضعیت بلیط است. $trackingCode = PNR:TicketNo */
    public function status(ApplicationInterface $account, string $trackingCode): array
    {
        $nira = NiraAccount::fromModel($account);
        [$pnr, $ticket] = array_pad(explode(':', $trackingCode, 2), 2, '');
        $done = $nira !== null && $ticket !== '' && $this->verified($nira, $pnr, $ticket);

        return ['status' => $done ? 'confirmed' : 'pending', 'remarks' => $done ? null : (string) __('refund.nira_unverified')];
    }

    /** بلیط در ETR مسترد (R) باشد و اگر هنوز در رزرو هست، آن‌جا هم R باشد */
    private function verified(NiraAccount $account, string $pnr, string $ticket): bool
    {
        try {
            if (! $this->isRefunded($this->queries->ticket($account, $ticket))) {
                return false;
            }
            $row = $this->ticketRow($this->queries->pnr($account, $pnr), $ticket);
        } catch (NiraException) {
            return false;
        }

        return $row === null || $row['status'] === 'R';
    }

    private function isRefunded(Ticket $ticket): bool
    {
        return in_array('R', array_column($ticket->history, 'Status'), true);
    }

    /** برگشتی = نرخ پایه − جریمه + مالیات‌های برگشتی؛ اگر نخواند حدس نمی‌زنیم */
    private function adds(Ticket $ticket, Penalty $penalty): bool
    {
        return $ticket->fare - $penalty->penalty + array_sum($penalty->refundedTaxes) === $penalty->refundedAmount;
    }

    /**
     * وضعیت رزرو پیش از استرداد.
     *
     * @return array{0:?string, 1:?array{0:string, 1:string, 2:string, 3:string}}
     *         [کلید پیام مانع، صندلی‌ای که باید آزاد شود: نام، نام خانوادگی، تاریخ، شماره پرواز]
     */
    private function inspect(Pnr $record, string $ticketNo, bool $released): array
    {
        $ticket = $this->ticketRow($record, $ticketNo);
        // فقط بلیط باز؛ استفاده‌شده یا مستردشده نه
        if ($ticket !== null && $ticket['status'] !== 'O') {
            return ['refund.nira_ticket_not_open', null];
        }
        if ($released || $record->status === 'CANCELLED') {
            return [null, null];
        }
        // پرواز لغوشده توسط ایرلاین (مستند: فقط سگمنت UN): جریمه‌ی استعلام‌شده جریمه‌ی انصراف مسافر است، پس دستی
        $statuses = array_map(fn (array $segment) => strtoupper((string) ($segment['FlightStatus'] ?? '')), $record->segments);
        if ($statuses !== [] && array_unique($statuses) === ['UN']) {
            return ['refund.nira_flight_cancelled', null];
        }
        // بلیط چندمسیره دستی استرداد شود
        if (count($record->segments) > 1) {
            return ['refund.nira_multi_segment', null];
        }

        $date = substr((string) ($record->segments[0]['DepartureDT'] ?? ''), 0, 10);
        $flight = (string) ($record->segments[0]['FlightNo'] ?? '');
        if ($ticket === null || ! str_contains($ticket['name'], '/') || $date === '' || $flight === '') {
            return ['refund.nira_seat_not_found', null];
        }
        [$last, $first] = explode('/', $ticket['name'], 2);

        return [null, [$first, $last, $date, $flight]];
    }

    private function ticketRow(Pnr $record, string $ticketNo): ?array
    {
        foreach ($record->tickets as $ticket) {
            if (ltrim($ticket['number'], '0') === ltrim($ticketNo, '0')) {
                return $ticket;
            }
        }

        return null;
    }

    private function mayHaveHappened(NiraException $e): bool
    {
        return in_array($e->error, [NiraError::Transport, NiraError::UnexpectedResponse], true)
            && preg_match('/could not resolve host|resolving timed out|cURL error 7:/i', $e->detail) !== 1;
    }
}
