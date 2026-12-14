<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Tax;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Ticket;

final class TicketParser
{
    public static function parse(array $data): ?Ticket
    {
        $number = Value::string($data['TicketNo'] ?? null);
        if ($number === '') {
            return null;
        }

        return new Ticket(
            $number,
            Value::string($data['PassengerFullName'] ?? null),
            Value::string($data['PAX'] ?? null),
            Value::money($data['Fare'] ?? null) ?? 0,
            Value::money($data['TotalPrice'] ?? null) ?? 0,
            Value::money($data['Comission'] ?? null), // املای خود نیرا
            array_map(fn (array $t) => new Tax(
                Value::string($t['TaxCode'] ?? null),
                Value::money($t['TaxAmount'] ?? null) ?? 0,
            ), Value::rows($data['TAXES'] ?? null)),
            Value::rows($data['History'] ?? null),
            Value::rows($data['COUPONS'] ?? null),
            Value::string(Value::rows($data['COUPONS'] ?? null)[0]['PNR'] ?? null),
        );
    }
}
