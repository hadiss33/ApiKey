<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Booking\PassengerRules;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Booking\ReserveParams;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\ReserveRequest;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraError;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraValidationException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Http\NiraTransport;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\Value;
use Closure;

/**
 * متدهای تغییردهنده‌ی نیرا روی WS2. هیچ‌کدام تکرار خودکار ندارند.
 */
final class NiraBookingCommands
{
    private ?Closure $tap = null;

    public function __construct(private readonly NiraTransport $transport, private readonly int $timeout = 90)
    {
    }

    public function tap(?Closure $tap): void
    {
        $this->tap = $tap;
    }

    /**
     * ساخت PNR (بدون صدور). پاسخ نرسیده/ناخوانا ⇒ OutcomeUnknown: ممکن است PNR ساخته شده باشد، پس دوباره نفرستید.
     *
     * @param list<string> $foreignClasses
     * @return string PNR
     */
    public function reserve(NiraAccount $account, ReserveRequest $request, array $foreignClasses = []): string
    {
        $errors = PassengerRules::check($request, $foreignClasses);
        if ($errors !== []) {
            throw new NiraValidationException($errors);
        }

        $method = 'ReservJS';
        try {
            $body = $this->transport->submit($account, $method, ReserveParams::build($request, $account->airline), $this->timeout);
        } catch (NiraException $e) {
            // اگر آدرس پیدا نشد یا اتصال برقرار نشد، درخواست اصلاً نرفته؛ بقیه‌ی خطاهای شبکه نامعلوم‌اند
            $sent = preg_match('/could not resolve host|resolving timed out|cURL error 7:/i', $e->detail) !== 1;
            throw $e->error === NiraError::Transport && $sent ? new NiraException(NiraError::OutcomeUnknown, $method, $e->detail) : $e;
        }
        $data = $this->read($account, $body);

        $row = Value::rows($data['AirReserve'] ?? null)[0] ?? null;
        $pnr = strtoupper(Value::string($row['PNR'] ?? null));
        // مستند: موفق فقط وقتی Error برابر «No Err» یا «Success» باشد
        $status = Value::string($row['Error'] ?? null);
        if (preg_match('/^[A-Z0-9]{5,6}$/', $pnr) && ($status === '' || preg_match('/^(no err|success)/i', $status) === 1)) {
            return $pnr;
        }

        $failure = NiraTransport::failure($account, $method, $body, $data);
        // «ناموفق» فقط وقتی خود نیرا رد کرده باشد. بدون قالب AirReserve فقط خطای شناخته‌شده‌ی مستند رد قطعی است؛
        // با قالب AirReserve هر متن خطا رد است، ولی پاسخ خالی یا «No Err» بدون PNR نامعلوم است.
        $rejected = match ($failure->error) {
            NiraError::UnexpectedResponse => false,
            NiraError::Unknown => $row !== null && preg_match('/^\s*(no err|success)/i', Value::string($row['Error'] ?? null)) !== 1,
            default => true,
        };

        throw $rejected ? $failure : new NiraException(NiraError::OutcomeUnknown, $method, $failure->detail);
    }

    /**
     * صدور بلیت (ETIssueJS). خودش تکرار نمی‌کند. خروجی نیرا همیشه JSON معتبر نیست، پس بلیت‌ها از متن خوانده می‌شوند.
     *
     * @param int|null $checkTotalPrice جمع PNR؛ اگر نخواند نیرا صادر نمی‌کند
     * @return array{tickets:list<array{name:string, number:string}>, raw:array}
     */
    public function issue(NiraAccount $account, string $pnr, string $email, ?int $checkTotalPrice = null): array
    {
        $method = 'ETIssueJS';
        $params = ['AirLine' => $account->airline, 'PNR' => $pnr, 'Email' => $email];
        if ($checkTotalPrice !== null) {
            $params['CheckTotalPrice'] = $checkTotalPrice;
        }
        $body = $this->transport->command($account, $method, $params, $this->timeout);
        $data = $this->read($account, $body);

        preg_match_all('/([A-Za-z][A-Za-z .]*\/[A-Za-z][A-Za-z .]*?)\s*=\s*(\d{10,14})/', str_replace('\\/', '/', $body), $matches, PREG_SET_ORDER);
        if ($matches !== []) {
            return [
                'tickets' => array_map(fn (array $m) => ['name' => trim($m[1]), 'number' => $m[2]], $matches),
                'raw' => $data !== [] ? $data : ['body' => $account->redact(mb_scrub($body, 'UTF-8'))],
            ];
        }

        // متن خطا ممکن است داخل خود «Tickets» باشد
        $error = NiraError::fromMessage($body);

        throw $error === NiraError::Unknown
            ? NiraTransport::failure($account, $method, $body, $data)
            : new NiraException($error, $method, mb_substr($account->redact(mb_scrub(strip_tags($body), 'UTF-8')), 0, 500));
    }

    /** آزاد کردن همه‌ی صندلی‌های PNR. «Already Cancelled» هم موفق است. */
    public function cancelPnr(NiraAccount $account, string $pnr): void
    {
        $method = 'CancelPNRJS';
        $body = $this->transport->command($account, $method, ['Airline' => $account->airline, 'PNR' => $pnr], $this->timeout);
        $data = $this->read($account, $body);

        $message = Value::string((Value::rows($data['AirCancelPNR'] ?? null)[0] ?? [])['Error'] ?? null);
        if (str_starts_with(strtolower($message), 'no error') || NiraError::fromMessage($message) === NiraError::AlreadyCancelled) {
            return;
        }

        throw NiraTransport::failure($account, $method, $body, $data);
    }

    /** آزاد کردن صندلی یک مسافر (برگشت‌ناپذیر). @return string PNR تازه در صورت جدا شدن، وگرنه خالی */
    public function cancelSeat(NiraAccount $account, string $pnr, string $firstName, string $lastName, string $date, string $flightNo): string
    {
        $method = 'CancelSeatJS';
        $body = $this->transport->command($account, $method, [
            'Airline' => $account->airline,
            'PNR' => $pnr,
            'PassengerName' => $firstName,
            'PassengerLastName' => $lastName,
            'DepartureDate' => $date,
            'FlightNo' => $flightNo,
        ], $this->timeout);
        $data = $this->read($account, $body);

        $row = Value::rows($data['AirCancelSeat'] ?? null)[0] ?? [];
        // مستند رشته‌ی "true" می‌دهد؛ بولین JSON هم پذیرفته می‌شود
        if (in_array(strtolower(Value::string($row['Done'] ?? null)), ['true', '1'], true)) {
            return Value::string($row['NewSplittedPNR'] ?? null);
        }

        throw NiraTransport::failure($account, $method, $body, $data);
    }

    /** ثبت استرداد مالی بلیط (برگشت‌ناپذیر). صندلی باید قبلاً آزاد شده باشد. */
    public function refundTicket(NiraAccount $account, string $ticketNo, int $fare, int $ku, int $lp, int $penalty): void
    {
        $method = 'ETRefundJS';
        $body = $this->transport->command($account, $method, [
            'AirLine' => $account->airline,
            'TicketNo' => $ticketNo,
            'Fare' => $fare,
            'KU' => $ku,
            'LP' => $lp,
            'Penalty' => $penalty,
        ], $this->timeout);
        $data = $this->read($account, $body);

        $row = Value::rows($data['AirNRSRefund'] ?? null)[0] ?? [];
        if (Value::string($row['Done'] ?? null) === '0') {
            return;
        }

        throw NiraTransport::failure($account, $method, $body, $data);
    }

    private function read(NiraAccount $account, string $body): array
    {
        if ($this->tap) {
            ($this->tap)($account->redact($body));
        }

        return NiraTransport::decode($body);
    }
}
