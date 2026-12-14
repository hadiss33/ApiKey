<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Pnr;

final class PnrParser
{
    public static function parse(array $data): ?Pnr
    {
        if (! isset($data['Status']) || ! isset($data['Segments'])) {
            return null;
        }

        // کلیدها در نیرا واقعاً «Passenfer…» هستند (غلط املایی خود سرویس)
        $passengers = array_map(fn (array $p) => [
            'first' => Value::string($p['PassenferFirstName'] ?? $p['PassengerFirstName'] ?? null),
            'last' => Value::string($p['PassenferLastName'] ?? $p['PassengerLastName'] ?? null),
            'type' => trim(Value::string($p['PassenferAgeType'] ?? $p['PassengerAgeType'] ?? null), '{}'),
        ], Value::rows($data['Passengers'] ?? null));

        $tickets = [];
        foreach (Value::rows($data['Tickets'] ?? null) as $row) {
            $value = Value::string($row['PassengerET'] ?? null);
            $at = strrpos($value, ':');
            if ($at === false) {
                continue;
            }
            $number = trim(substr($value, $at + 1));
            if ($number === '') {
                continue;
            }
            $tickets[] = [
                'name' => trim(substr($value, 0, $at)),
                'number' => $number,
                'status' => Value::string($row['ETStatus'] ?? null),
            ];
        }

        return new Pnr(
            Value::string($data['Status']),
            Value::rows($data['Segments']),
            $passengers,
            $tickets,
            Value::money($data['TotalPrice'] ?? null),
        );
    }
}
