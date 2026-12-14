<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Fare;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Flight;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Penalty;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Pnr;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Ticket;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Http\NiraTransport;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\AvailabilityParser;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\FareParser;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\PenaltyParser;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\PnrParser;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\TicketParser;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\Value;
use Closure;

/**
 * متدهای فقط‌خواندنی نیرا (WS1). هیچ‌کدام چیزی روی نیرا تغییر نمی‌دهند.
 * هر شکست ⇒ NiraException. tap (اختیاری) بدنه‌ی خام را برای عیب‌یابی می‌گیرد (رمز حذف شده).
 */
final class NiraQueries
{
    private ?Closure $tap = null;

    public function __construct(private readonly NiraTransport $transport, private readonly int $slowTimeout = 120)
    {
    }

    public function tap(?Closure $tap): void
    {
        $this->tap = $tap;
    }

    /** @return list<Flight> */
    public function availability(NiraAccount $account, string $origin, string $destination, string $date): array
    {
        return $this->call($account, 'AvailabilityFareJS.jsp', [
            'AirLine' => $account->airline,
            'cbSource' => $origin,
            'cbTarget' => $destination,
            'DepartureDate' => $date,
            'cbAdultQty' => 1,
            'cbChildQty' => 0,
            'cbInfantQty' => 0,
        ], fn (array $data) => isset($data['AvailableFlights']) && is_array($data['AvailableFlights'])
            ? AvailabilityParser::parse($data, $account->airline, $date)
            : null);
    }

    public function fare(NiraAccount $account, string $origin, string $destination, string $class, string $flightNo, string $date): Fare
    {
        return $this->call($account, 'FareJS.jsp', [
            'AirLine' => '*',
            'Route' => $origin . '-' . $destination,
            'RBD' => $class,
            'FlightNo' => $flightNo,
            'DepartureDate' => $date,
        ], FareParser::parse(...));
    }

    /** @return list<array<string, mixed>> */
    public function flights(NiraAccount $account, string $from, string $to): array
    {
        return $this->call(
            $account,
            'NRSCWS.jsp',
            ['ModuleType' => 'SP', 'ModuleName' => 'Flights', 'FromDate' => $from, 'ToDate' => $to],
            fn (array $data) => isset($data['NRSFlights']) && is_array($data['NRSFlights']) ? Value::rows($data['NRSFlights']) : null,
            $this->slowTimeout,
        );
    }

    /** @return array<string, string> کد کلاس (RBD) ← کابین */
    public function flightClasses(NiraAccount $account): array
    {
        return $this->call($account, 'NRSCWS.jsp', ['ModuleType' => 'SP', 'ModuleName' => 'FlightClasses'], function (array $data) {
            if (! isset($data['NRSFlightClasses']) || ! is_array($data['NRSFlightClasses'])) {
                return null;
            }
            $map = [];
            foreach (Value::rows($data['NRSFlightClasses']) as $row) {
                $map[Value::string($row['FlightClassCode'] ?? null)] = Value::string($row['CabinClass'] ?? null);
            }

            return $map;
        });
    }

    /** @return list<string> کلاس‌هایی که در پرواز داخلی مخصوص اتباع خارجی است */
    public function foreignNationalClasses(NiraAccount $account): array
    {
        return $this->call($account, 'NRSCWS.jsp', ['ModuleType' => 'SP', 'ModuleName' => 'ForeignNationalsClasses'], function (array $data) {
            if (! isset($data['NRSForeignNationalsClasses']) || ! is_array($data['NRSForeignNationalsClasses'])) {
                return null;
            }

            return array_values(array_filter(array_map(
                fn (array $row) => Value::string($row['FlightClasse'] ?? $row['FlightClass'] ?? null),
                Value::rows($data['NRSForeignNationalsClasses']),
            )));
        });
    }

    public function pnr(NiraAccount $account, string $pnr): Pnr
    {
        return $this->call($account, 'NRSRT.jsp', ['AirLine' => $account->airline, 'PNR' => $pnr], PnrParser::parse(...));
    }

    public function ticket(NiraAccount $account, string $ticketNo): Ticket
    {
        return $this->call($account, 'NRSETR.jsp', ['AirLine' => $account->airline, 'TicketNo' => $ticketNo], TicketParser::parse(...));
    }

    /** پاسخ خام RT (پنل همان کلیدهای نیرا را نشان می‌دهد) */
    public function rawPnr(NiraAccount $account, string $pnr): array
    {
        return $this->call($account, 'NRSRT.jsp', ['AirLine' => $account->airline, 'PNR' => $pnr], fn (array $data) => PnrParser::parse($data) === null ? null : $data);
    }

    public function rawTicket(NiraAccount $account, string $ticketNo): array
    {
        return $this->call($account, 'NRSETR.jsp', ['AirLine' => $account->airline, 'TicketNo' => $ticketNo], fn (array $data) => TicketParser::parse($data) === null ? null : $data);
    }

    /** خروجی متنی یک دستور ترمینال (فقط دستورهای خواندنی مثل DMB) */
    public function command(NiraAccount $account, string $command): string
    {
        return $this->call($account, 'NRSCommand.jsp', ['AirLine' => $account->airline, 'Command' => $command], fn (array $data) => is_string($data['AirNRSCommand']['Response'] ?? null) ? $data['AirNRSCommand']['Response'] : null);
    }

    /** $now = true ⇒ «اگر همین حالا صندلی کنسل شود» (NRSPenaltyNow) */
    public function penalty(NiraAccount $account, string $ticketNo, bool $now): Penalty
    {
        $method = $now ? 'NRSPenaltyNow.jsp' : 'NRSPenalty.jsp';

        return $this->call($account, $method, ['AirLine' => $account->airline, 'TicketNo' => $ticketNo], PenaltyParser::parse(...));
    }

    /** @param Closure(array): mixed $parse  null = پاسخ خطا */
    private function call(NiraAccount $account, string $method, array $params, Closure $parse, ?int $timeout = null): mixed
    {
        $body = $this->transport->read($account, $method, $params, $timeout);
        if ($this->tap) {
            ($this->tap)($account->redact($body));
        }

        $data = NiraTransport::decode($body);

        return $parse($data) ?? throw NiraTransport::failure($account, $method, $body, $data);
    }
}
