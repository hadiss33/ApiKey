<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\AirPlus\V1\Refund;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Flights\Infrastructure\Providers\AirPlus\V1\AirPlusApi;
use App\Services\Refund\Contracts\RefundProvider;
use Throwable;

/**
 * استرداد ایرپلاس (چارتر خودمان) از همان واسط AirPlusApi. جریمه را قوانین استرداد چارتر تعیین می‌کند
 * و نتیجه فوری است (کد پیگیری ندارد).
 */
class AirPlusRefundProvider implements RefundProvider
{
    public function accounts(array $supplierIds, int $branch, ?string $airline = null): iterable
    {
        return [(new ApplicationInterface)->forceFill(['branch' => $branch])];
    }

    public function quote(ApplicationInterface $account, string $pnr, string $ticket): array
    {
        $fail = fn (?string $error, ?array $raw = null) => ['ok' => false, 'payable' => 0, 'payback' => 0, 'penalty' => 0,
            'percent' => 0, 'no_show' => false, 'error' => $error, 'raw' => $raw];

        try {
            $answer = $this->call('penalty', ['type' => 'route', 'reservation_code' => $pnr], (int) $account->branch);
        } catch (Throwable $e) {
            report($e);

            return $fail(null);
        }

        if (! is_array($answer) || empty($answer['refundable'])) {
            return $fail(is_string($answer) ? $answer : (string) __('refund.supplier_not_refundable'), is_array($answer) ? $answer : null);
        }

        $price = (int) round((float) ($answer['price'] ?? 0));
        $penalty = (int) round((float) ($answer['penalty'] ?? 0));

        return [
            'ok' => true,
            'payable' => $price,
            'payback' => max(0, $price - $penalty),
            'penalty' => $penalty,
            'percent' => $price > 0 ? (int) round($penalty * 100 / $price) : 0,
            'no_show' => false,
            'error' => null,
            'raw' => $answer,
        ];
    }

    public function refund(ApplicationInterface $account, string $pnr, string $ticket, int $penalty, int $reason, ?string $remarks, ?array $file): array
    {
        $result = fn (string $outcome, ?string $error = null, ?array $raw = null) => ['outcome' => $outcome, 'tracking' => null, 'error' => $error, 'raw' => $raw];

        // جریمه‌ی چارتر زمان‌دار است؛ اگر با استعلام فرق کرده، باطل نمی‌شود
        $now = $this->quote($account, $pnr, $ticket);
        if (! $now['ok']) {
            return $result('failed', $now['error']);
        }
        if ($now['penalty'] !== $penalty) {
            return $result('failed', (string) __('refund.penalty_changed'));
        }

        try {
            $answer = $this->call('refund', ['type' => 'route', 'reserve_id' => $pnr, 'description' => $remarks], (int) $account->branch);
        } catch (Throwable $e) {
            report($e);

            return $result('unknown');
        }

        if (is_array($answer) && ! empty($answer['refund_id'])) {
            return $result('confirmed', raw: $answer);
        }

        return is_string($answer) ? $result('failed', $answer) : $result('unknown');
    }

    public function status(ApplicationInterface $account, string $trackingCode): array
    {
        return ['status' => 'pending', 'remarks' => null];
    }

    protected function call(string $method, array $data, int $branch): mixed
    {
        return AirPlusApi::sendRequest($method, $data, 'flight', $branch);
    }
}
