<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Ravis\V2\Refund;

use App\Models\Official\Panel\ApplicationInterface;
use App\Models\TemporaryReservation;
use App\Services\Refund\Contracts\RefundProvider;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * استرداد راویس: ravisViewFinePrice (استعلام) و ravisCancel (برگشت‌ناپذیر). هر دو «شماره درخواست» (ReqNo) و «ردیف مسافر» می‌خواهند
 * و پاسخ استعلام نام یا شماره‌ی بلیط ندارد؛ پس ردیف از فهرست رفرنس پیدا می‌شود و تا تأیید ترتیب آن روی راویس واقعی،
 * فقط رزرو تک‌مسافر پذیرفته می‌شود (ravis.refund.multi_passenger).
 */
final class RavisRefundProvider implements RefundProvider
{
    private const BASE = 'https://ravisservice.ir/api/flights/v2/';

    /** مستند «Refrence» نوشته و کد قدیمی «Reference»؛ هر کدام ۴۰۴ نبود همان */
    private const REFERENCE_METHODS = ['ravisRefrenceList', 'ravisReferenceList'];

    public function accounts(array $supplierIds, int $branch, ?string $airline = null): iterable
    {
        // همه‌ی خریدهای راویس با حساب خود شعبه یا حساب مرکزی انجام می‌شوند (CustomerId)
        return ApplicationInterface::query()
            ->where('object_type', 'colleague')->where('type', 'api')->where('service', 'ravis')
            ->whereIn('branch', array_unique([$branch, 1]))
            ->orderByDesc('status')
            ->orderByRaw('branch = ? desc', [$branch])
            ->orderBy('id')
            ->get();
    }

    public function quote(ApplicationInterface $account, string $pnr, string $ticket): array
    {
        $fail = fn (string $error, ?array $raw = null) => ['ok' => false, 'payable' => 0, 'payback' => 0, 'penalty' => 0,
            'percent' => 0, 'no_show' => false, 'error' => $error, 'raw' => $raw];

        try {
            $found = $this->locate($account, $pnr, $ticket);
            if (isset($found['error'])) {
                return $fail($found['error']);
            }
            $response = $this->post($account, 'ravisViewFinePrice', ['ReqNo' => $found['req_no'], 'Row' => $found['row']]);
        } catch (Throwable $e) {
            return $fail($this->redact($e->getMessage(), $account));
        }

        $raw = $response->json();
        if (! is_array($raw) || ! $response->successful() || ! $this->isOk($raw)) {
            return $fail($this->errorOf($raw, $response, $account), is_array($raw) ? $raw : null);
        }

        $result = $raw['Result'] ?? [];
        $result = isset($result[0]) ? $result[0] : $result;
        if (! isset($result['TicketPrice'], $result['FinePrice'], $result['FeeGet'])) {
            return $fail((string) __('refund.ravis_invalid_response'), $raw);
        }
        $payable = (int) $result['TicketPrice'];
        $penalty = (int) $result['FinePrice'];

        return [
            'ok' => true,
            'payable' => $payable,
            'payback' => (int) $result['FeeGet'],
            'penalty' => $penalty,
            'percent' => $payable > 0 ? (int) round($penalty * 100 / $payable) : 0,
            'no_show' => false,
            'error' => null,
            'raw' => $raw + ['request' => ['ReqNo' => $found['req_no'], 'Row' => $found['row']]],
        ];
    }

    public function refund(ApplicationInterface $account, string $pnr, string $ticket, int $penalty, int $reason, ?string $remarks, ?array $file): array
    {
        $result = fn (string $outcome, ?string $error = null, ?array $raw = null, ?string $tracking = null) => compact('outcome', 'tracking', 'error', 'raw');

        if (! config('ravis.refund.enabled')) {
            return $result('failed', (string) __('refund.ravis_disabled'));
        }

        // بررسی دوباره (فقط خواندنی): جریمه همان باشد که اپراتور دیده
        $quote = $this->quote($account, $pnr, $ticket);
        if (! $quote['ok']) {
            return $result('failed', $quote['error'], $quote['raw']);
        }
        if ($quote['penalty'] !== $penalty) {
            return $result('failed', (string) __('refund.penalty_changed'), $quote['raw']);
        }

        try {
            $response = $this->post($account, 'ravisCancel', $quote['raw']['request']);
        } catch (Throwable $e) {
            // ممکن است درخواست رسیده باشد؛ هرگز «ناموفق» حساب نمی‌شود، مگر اصلاً وصل نشده باشیم
            $sent = preg_match('/could not resolve host|resolving timed out|cURL error 7:/i', $e->getMessage()) !== 1;

            return $result($sent ? 'unknown' : 'failed', $this->redact($e->getMessage(), $account));
        }

        $raw = $response->json();
        if (! is_array($raw) || ! $response->successful()) {
            return $result('unknown', 'HTTP ' . $response->status(), is_array($raw) ? $raw : null);
        }
        if (strcasecmp((string) ($raw['Status'] ?? ''), 'Error') === 0) {
            return $result('failed', $this->errorOf($raw, $response, $account), $raw);
        }
        if (! $this->isOk($raw)) {
            return $result('unknown', 'HTTP ' . $response->status(), $raw);
        }

        return $result('confirmed', raw: $raw, tracking: is_scalar($raw['Result'] ?? null) ? (string) $raw['Result'] : null)
            + ['payback' => $quote['payback'], 'penalty' => $quote['penalty']];
    }

    /** راویس درخواست «در انتظار» ندارد */
    public function status(ApplicationInterface $account, string $trackingCode): array
    {
        return ['status' => 'pending', 'remarks' => null];
    }

    /**
     * شماره درخواست و ردیف این بلیط. خود فهرست رفرنس ثابت می‌کند که بلیط مال همین درخواست و حساب است.
     *
     * @return array{req_no:int, row:int}|array{error:string}
     */
    private function locate(ApplicationInterface $account, string $reqNo, string $ticket): array
    {
        $reqNo = $reqNo !== '' ? $reqNo : $this->storedReqNo($ticket);
        if ($reqNo === '') {
            return ['error' => (string) __('refund.ravis_no_request_number')];
        }

        foreach (self::REFERENCE_METHODS as $method) {
            $response = $this->post($account, $method, ['ReqNo' => (int) $reqNo]);
            if ($response->status() !== 404) {
                break;
            }
        }

        $raw = $response->json();
        if (! is_array($raw) || ! $response->successful() || ! $this->isOk($raw)) {
            return ['error' => $this->errorOf($raw, $response, $account)];
        }

        $passengers = array_values(array_filter((array) ($raw['Result'] ?? []), 'is_array'));
        $index = null;
        foreach ($passengers as $key => $passenger) {
            if (trim((string) ($passenger['TicketNo'] ?? '')) === $ticket) {
                $index = $key;
                break;
            }
        }
        if ($index === null) {
            return ['error' => (string) __('refund.ravis_ticket_not_found')];
        }
        if (count($passengers) > 1 && ! config('ravis.refund.multi_passenger')) {
            return ['error' => (string) __('refund.ravis_multi_passenger')];
        }

        return ['req_no' => (int) $reqNo, 'row' => $index + 1];
    }

    /** فروش‌های قبلی ReqNo را روی آیتم ندارند؛ شاید پاسخ خام خرید در temporary_reservations مانده باشد */
    private function storedReqNo(string $ticket): string
    {
        $rows = TemporaryReservation::query()
            ->where('reservation', 'like', '%' . addcslashes($ticket, '%_\\') . '%')
            ->orderByDesc('id')->limit(5)->pluck('reservation');

        foreach ($rows as $row) {
            if (($reqNo = $this->reqNoIn(json_decode((string) $row, true), $ticket)) !== '') {
                return $reqNo;
            }
        }

        return '';
    }

    private function reqNoIn(mixed $node, string $ticket): string
    {
        if (! is_array($node)) {
            return '';
        }
        if (trim((string) ($node['TicketNo'] ?? '')) === $ticket && ! empty($node['ReqNo'])) {
            return (string) $node['ReqNo'];
        }
        foreach ($node as $child) {
            if (($reqNo = $this->reqNoIn($child, $ticket)) !== '') {
                return $reqNo;
            }
        }

        return '';
    }

    private function post(ApplicationInterface $account, string $method, array $body): Response
    {
        return Http::connectTimeout(5)->timeout((int) config('flight_refund.timeout', 60))->acceptJson()
            ->post(self::BASE . $method, ['CustomerId' => $account->username] + $body);
    }

    private function isOk(array $raw): bool
    {
        return strcasecmp((string) ($raw['Status'] ?? ''), 'Ok') === 0;
    }

    private function errorOf(mixed $raw, Response $response, ApplicationInterface $account): string
    {
        $message = is_array($raw) ? trim(($raw['ErrorCode'] ?? '') . ' ' . ($raw['ErrorMessage'] ?? $raw['Message'] ?? '')) : '';

        return $message === '' ? 'HTTP ' . $response->status() : $this->redact($message, $account);
    }

    private function redact(string $text, ApplicationInterface $account): string
    {
        return str_replace(array_filter([(string) $account->username]), '***', $text);
    }
}
