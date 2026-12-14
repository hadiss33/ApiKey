<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Sales;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraError;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Mapper\NiraResultMapper;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraAccount;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraAccountResolver;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraQueries;
use Closure;

/** استعلام‌های فقط‌خواندنی پنل و کرون؛ خروجی همان شکل قبلی و خطا = ['status' => false, ...]. */
final class NiraInquiry
{
    public function __construct(private readonly NiraAccountResolver $accounts, private readonly NiraQueries $queries)
    {
    }

    public function ticket(string $airline, mixed $ticketNo, mixed $branch): array
    {
        return $this->guard($airline, $branch, false, fn (NiraAccount $a) => NiraResultMapper::ticket($this->queries->rawTicket($a, trim((string) $ticketNo))));
    }

    public function pnr(string $airline, mixed $pnr, mixed $branch): array
    {
        return $this->guard($airline, $branch, true, fn (NiraAccount $a) => $this->queries->rawPnr($a, trim((string) $pnr)));
    }

    /** متن DMB یک بلیت (مبالغ استرداد)؛ null = در دسترس نیست */
    public function refundData(string $airline, mixed $ticketNo, mixed $branch): ?array
    {
        $account = $this->accounts->find($airline, $branch);
        if ($account === null) {
            return null;
        }
        try {
            $text = $this->queries->command($account, 'DMB' . trim((string) $ticketNo));
        } catch (NiraException $e) {
            report($e);

            return null;
        }

        return $text === '' ? null : NiraResultMapper::refundData($text);
    }

    public function hasFlights(string $airline, string $origin, string $destination, string $date, mixed $branch): bool
    {
        $account = $this->accounts->find($airline, $branch);
        if ($account === null) {
            return false;
        }
        try {
            return $this->queries->availability($account, $origin, $destination, $date) !== [];
        } catch (NiraException) {
            return false;
        }
    }

    private function guard(string $airline, mixed $branch, bool $activeOnly, Closure $call): array
    {
        $account = $this->accounts->find($airline, $branch, $activeOnly);
        if ($account === null) {
            return ['status' => false, 'time' => time(), 'message' => (string) __(NiraError::InvalidAccount->translationKey())];
        }
        try {
            return $call($account);
        } catch (NiraException $e) {
            report($e);

            return ['status' => false, 'time' => time(), 'message' => $e->userMessage()];
        }
    }
}
