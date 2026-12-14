<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Refund;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\Refund\Contracts\RefundProvider;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/** استرداد سپهر: GetPenalty / DoRefund / GetStatus نسخه‌ی V3 (هر سه با Credential تو در تو) */
final class SepehrRefundProvider implements RefundProvider
{
    private const BASE = '/api/Partners/Flight/Refund/V3/';

    public function accounts(array $supplierIds, int $branch, ?string $airline = null): iterable
    {
        if ($supplierIds === []) {
            return [];
        }

        // شناسه‌ی ذخیره‌شده گاهی شناسه‌ی سپهر است و گاهی همکار داخلی (نگاشت mapping_colleagues)
        $mapped = DB::table('mapping_colleagues')->whereIn('colleague', $supplierIds)->whereNotNull('sepehr')->pluck('sepehr')->all();
        $objects = array_values(array_unique(array_merge($supplierIds, array_map('intval', $mapped))));

        return ApplicationInterface::query()
            ->where('object_type', 'colleague')->where('type', 'api')->where('service', 'sepehr')
            ->whereIn('object', $objects)->whereIn('branch', [$branch, 1])
            ->orderByDesc('status')
            ->orderByRaw('branch = ? desc', [$branch])
            ->orderByRaw('object = ? desc', [$supplierIds[0]])
            ->orderBy('id')
            ->get();
    }

    public function quote(ApplicationInterface $account, string $pnr, string $ticket): array
    {
        $fail = fn (?string $error, ?array $raw = null) => ['ok' => false, 'payable' => 0, 'payback' => 0, 'penalty' => 0,
            'percent' => 0, 'no_show' => false, 'error' => $error, 'raw' => $raw];

        try {
            $response = $this->post($account, 'GetPenalty', ['Pnr' => $pnr, 'SegmentList' => [['TicketNumber' => $ticket]]]);
        } catch (Throwable $e) {
            return $fail($this->redact($e->getMessage(), $account));
        }

        $raw = $response->json();
        if (! is_array($raw)) {
            return $fail('HTTP ' . $response->status());
        }
        $error = $this->errorOf($raw, $account);
        if ($error !== null || ! $response->successful()) {
            return $fail($error ?? 'HTTP ' . $response->status(), $raw);
        }

        foreach ($raw['PassengerList'] ?? [] as $passenger) {
            if ((string) ($passenger['TicketNumber'] ?? '') === $ticket && isset($passenger['AmountThatShouldPayBackToPassenger'])) {
                return [
                    'ok' => true,
                    'payable' => (int) round((float) ($passenger['Payable'] ?? 0)),
                    'payback' => (int) round((float) $passenger['AmountThatShouldPayBackToPassenger']),
                    'penalty' => (int) round((float) ($passenger['PenaltyAmountThatPassengerShouldPay'] ?? 0)),
                    'percent' => (int) ($passenger['PenaltyPercent'] ?? 0),
                    'no_show' => (bool) ($raw['IsNoShow'] ?? false),
                    'error' => null,
                    'raw' => $raw,
                ];
            }
        }

        return $fail('Error1017-TicketNumberNotFound', $raw);
    }

    public function refund(ApplicationInterface $account, string $pnr, string $ticket, int $penalty, int $reason, ?string $remarks, ?array $file): array
    {
        $result = fn (string $outcome, ?string $tracking = null, ?string $error = null, ?array $raw = null) => compact('outcome', 'tracking', 'error', 'raw');

        try {
            $response = $this->post($account, 'DoRefund', [
                'Pnr' => $pnr,
                'SegmentList' => [['TicketNumber' => $ticket, 'PenaltyAmountThatPassengerShouldPay' => $penalty]],
                'Reason' => $reason,
                'Remarks' => $remarks,
                'ETicketFileContent' => $file['content'] ?? null,
                'ETicketFileName' => $file['name'] ?? null,
            ]);
        } catch (Throwable $e) {
            // ممکن است درخواست رسیده باشد؛ هرگز «ناموفق» حساب نمی‌شود
            return $result('unknown', error: $this->redact($e->getMessage(), $account));
        }

        $raw = $response->json();
        if (! is_array($raw)) {
            return $result('unknown', error: 'HTTP ' . $response->status());
        }
        if (($error = $this->errorOf($raw, $account)) !== null) {
            return $result('failed', error: $error, raw: $raw);
        }
        if (! $response->successful() || ! array_key_exists('TrackingCode', $raw)) {
            return $result('unknown', error: 'HTTP ' . $response->status(), raw: $raw);
        }

        return empty($raw['TrackingCode'])
            ? $result('confirmed', raw: $raw)
            : $result('pending', (string) $raw['TrackingCode'], raw: $raw);
    }

    public function status(ApplicationInterface $account, string $trackingCode): array
    {
        try {
            $raw = $this->post($account, 'GetStatus', ['TrackingCode' => $trackingCode])->json();
        } catch (Throwable) {
            return ['status' => 'pending', 'remarks' => null];
        }

        return [
            'status' => match ($raw['Status'] ?? null) {
                'Confirmed' => 'confirmed',
                'Rejected' => 'rejected',
                default => 'pending',
            },
            'remarks' => $raw['SupplierRemarks'] ?? null,
        ];
    }

    private function post(ApplicationInterface $account, string $method, array $body): Response
    {
        return Http::connectTimeout(5)->timeout((int) config('flight_refund.timeout', 60))->acceptJson()->post(
            rtrim((string) $account->url, '/') . self::BASE . $method,
            ['Credential' => ['Username' => $account->username, 'Password' => md5((string) $account->password)]] + $body
        );
    }

    private function errorOf(array $raw, ApplicationInterface $account): ?string
    {
        $message = $raw['ErrorMessage'] ?? $raw['Message'] ?? null;
        if ($message === null && empty($raw['ExceptionType'])) {
            return null;
        }

        return $this->redact(trim(($raw['ExceptionType'] ?? '') . ' ' . $message), $account);
    }

    private function redact(string $text, ApplicationInterface $account): string
    {
        return str_replace(array_filter([(string) $account->username, (string) $account->password, md5((string) $account->password)]), '***', $text);
    }
}
