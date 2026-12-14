<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Booking;

use DateTimeImmutable;

/** گروه سنی در روز پرواز طبق مستند: زیر ۲ سال نوزاد، ۲ تا ۱۲ کودک، بالاتر بزرگسال */
enum AgeGroup: int
{
    case Adult = 0;
    case Child = 1;
    case Infant = 2;

    public static function years(string $birthDate, string $onDate): int
    {
        return (new DateTimeImmutable($birthDate))->diff(new DateTimeImmutable($onDate))->y;
    }

    public static function of(string $birthDate, string $onDate): self
    {
        $years = self::years($birthDate, $onDate);

        return match (true) {
            $years < 2 => self::Infant,
            $years < 12 => self::Child,
            default => self::Adult,
        };
    }
}
