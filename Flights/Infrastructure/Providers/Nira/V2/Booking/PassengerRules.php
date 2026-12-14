<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Booking;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Passenger;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\ReserveRequest;
use DateTimeImmutable;

/**
 * قواعد مسافر نیرا که باید «قبل از گرفتن پول» بررسی شوند. خالص، بدون Laravel.
 * خروجی: فهرست ['rule' => کلید nira.rules.*, 'passenger' => شماره از ۱ یا null].
 */
final class PassengerRules
{
    private const MAX_PASSENGERS = 9;
    private const MAX_CHILDREN_PER_ADULT = 4;

    /**
     * @param list<string> $foreignClasses کلاس‌های مخصوص اتباع خارجی (خالی = بدون محدودیت)
     * @return list<array{rule:string, passenger:int|null}>
     */
    public static function check(ReserveRequest $request, array $foreignClasses = []): array
    {
        $errors = [];
        $add = function (string $rule, ?int $passenger = null) use (&$errors) {
            $errors[] = ['rule' => $rule, 'passenger' => $passenger];
        };

        $count = count($request->passengers);
        if ($count < 1 || $count > self::MAX_PASSENGERS) {
            $add('passenger_count');
        }
        if ($request->contacts === [] || array_filter($request->contacts, fn (string $c) => ! self::isContact($c)) !== []) {
            $add('contact');
        }

        $groups = [AgeGroup::Adult->value => 0, AgeGroup::Child->value => 0, AgeGroup::Infant->value => 0];

        foreach (array_values($request->passengers) as $index => $passenger) {
            $number = $index + 1;

            foreach ([$passenger->firstName, $passenger->lastName] as $name) {
                // «_» و علامت‌ها قالب edtID را خراب می‌کنند
                if (! preg_match('/^[A-Za-z][A-Za-z ]*$/', $name)) {
                    $add('latin_name', $number);
                    break;
                }
            }
            if (! in_array($passenger->gender, ['M', 'F'], true)) {
                $add('gender', $number);
            }
            if (! self::isDate($passenger->birthDate) || $passenger->birthDate > $request->departureDate) {
                $add('birth_date', $number);
                continue;
            }
            $groups[AgeGroup::of($passenger->birthDate, $request->departureDate)->value]++;

            $iranian = $passenger->nationality === 'IRN';

            if (self::usesNationalCode($passenger, $request->domestic)) {
                if (! self::isNationalCode((string) $passenger->nationalCode)) {
                    $add('national_code', $number);
                }
            } elseif (! self::hasPassport($passenger, $request->departureDate)) {
                $add('passport', $number);
            }

            if ($request->domestic && $foreignClasses !== [] && $iranian === in_array($request->class, $foreignClasses, true)) {
                $add('class_nationality', $number);
            }
        }

        if ($count > 0 && $groups[AgeGroup::Adult->value] === 0) {
            $add('adult_required');
        } elseif ($groups[AgeGroup::Child->value] > self::MAX_CHILDREN_PER_ADULT * $groups[AgeGroup::Adult->value]) {
            $add('children_per_adult');
        }

        return $errors;
    }

    /** ایرانی در پرواز داخلی = کد ملی؛ بقیه = گذرنامه */
    public static function usesNationalCode(Passenger $passenger, bool $domestic): bool
    {
        return $domestic && $passenger->nationality === 'IRN';
    }

    public static function isNationalCode(string $code): bool
    {
        if (! preg_match('/^\d{10}$/', $code) || preg_match('/^(\d)\1{9}$/', $code)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $code[$i] * (10 - $i);
        }
        $rest = $sum % 11;

        return (int) $code[9] === ($rest < 2 ? $rest : 11 - $rest);
    }

    private static function hasPassport(Passenger $passenger, string $departureDate): bool
    {
        return preg_match('/^[A-Za-z0-9]{5,20}$/', (string) $passenger->passportNumber) === 1
            && preg_match('/^[A-Z]{3}$/', (string) $passenger->passportCountry) === 1
            && preg_match('/^[A-Z]{3}$/', $passenger->nationality) === 1
            && self::isDate((string) $passenger->passportExpiry)
            && $passenger->passportExpiry > $departureDate;
    }

    private static function isContact(string $contact): bool
    {
        return preg_match('/^\+?\d{8,15}$/', $contact) === 1 || filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function isDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
