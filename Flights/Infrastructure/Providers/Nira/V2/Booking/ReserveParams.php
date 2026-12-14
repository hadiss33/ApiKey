<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Booking;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Passenger;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\ReserveRequest;
use DateTimeImmutable;

/** ساخت پارامترهای ReservJS (بدون نام کاربری/رمز). ورودی باید قبلاً از PassengerRules رد شده باشد. */
final class ReserveParams
{
    public static function build(ReserveRequest $request, string $airline): array
    {
        // مستند: نفر اول باید بزرگسال باشد
        $passengers = array_values($request->passengers);
        usort($passengers, fn (Passenger $a, Passenger $b) => AgeGroup::of($a->birthDate, $request->departureDate)->value
            <=> AgeGroup::of($b->birthDate, $request->departureDate)->value);

        $params = [
            'AirLine' => $airline,
            'cbSource' => $request->origin,
            'cbTarget' => $request->destination,
            'FlightClass' => $request->class,
            'FlightNo' => $request->flightNo,
            // مستند: وقتی DepartureDate هست، Day/Month خالی
            'Day' => '',
            'Month' => '',
            'DepartureDate' => $request->departureDate,
            'No' => count($passengers),
            'edtContact' => implode('|', $request->contacts),
        ];

        foreach ($passengers as $index => $passenger) {
            $n = $index + 1;
            $params['edtName' . $n] = self::name($passenger->firstName) . ($passenger->gender === 'M' ? 'MR' : 'MS');
            $params['edtLast' . $n] = self::name($passenger->lastName);
            $params['edtAge' . $n] = AgeGroup::years($passenger->birthDate, $request->departureDate);
            $params['edtID' . $n] = self::document($passenger, $request->domestic);
        }

        return $params;
    }

    public static function document(Passenger $passenger, bool $domestic): string
    {
        $birth = self::date($passenger->birthDate);

        if (PassengerRules::usesNationalCode($passenger, $domestic)) {
            // I_IssuedBy_NationalId_BirthCountry_Birth_Gender_Expiry_Last_First (فقط کد ملی و تولد اجباری)
            return "I__{$passenger->nationalCode}__{$birth}_{$passenger->gender}___";
        }

        return implode('_', [
            'P',
            $passenger->passportCountry,
            strtoupper((string) $passenger->passportNumber),
            $passenger->nationality,
            $birth,
            $passenger->gender,
            self::date((string) $passenger->passportExpiry),
            self::name($passenger->lastName),
            self::name($passenger->firstName),
        ]);
    }

    private static function name(string $name): string
    {
        return strtoupper(trim((string) preg_replace('/\s+/', ' ', $name)));
    }

    /** DDMONYY میلادی، مثل 01SEP89 */
    private static function date(string $date): string
    {
        return strtoupper((new DateTimeImmutable($date))->format('dMy'));
    }
}
