<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Fare;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\PassengerFare;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Tax;

final class FareParser
{
    /** null = پاسخ بدون نرخ بزرگسال (خطا) */
    public static function parse(array $data): ?Fare
    {
        $adult = self::passenger($data, 'Adult');
        if (isset($data['Error']) || $adult === null) {
            return null;
        }

        return new Fare(
            $adult,
            self::passenger($data, 'Child'),
            self::passenger($data, 'Infant'),
            Value::string($data['BaggageAllowanceWeight'] ?? null) ?: null,
            Value::string($data['BaggageAllowancePieces'] ?? null) ?: null,
            Value::string($data['CRCNRules'] ?? null),
            Value::string($data['EligibilityText'] ?? null),
        );
    }

    private static function passenger(array $data, string $type): ?PassengerFare
    {
        $fare = Value::money($data[$type . 'Fare'] ?? null);
        $total = Value::money($data[$type . 'TotalPrice'] ?? null);
        if ($fare === null || $total === null || $total <= 0) {
            return null;
        }

        return new PassengerFare($fare, $total, self::taxes(Value::string($data[$type . 'Taxes'] ?? null)));
    }

    /**
     * «I6:30000.0,EN_Desc:…,FA_Desc:…$V0:495000.0,EN_Desc:…». هر مالیات با «$» تمام می‌شود،
     * پس ویرگول داخل توضیح چیزی را خراب نمی‌کند.
     *
     * @return list<Tax>
     */
    public static function taxes(string $raw): array
    {
        $taxes = [];

        foreach (explode('$', $raw) as $part) {
            if (! preg_match('/^[\s,]*([A-Z0-9]{2,3})\s*:\s*([\d.]+)(.*)$/su', $part, $match)) {
                continue;
            }
            preg_match('/EN_Desc:(.*?)(?=,\s*FA_Desc:|$)/su', $match[3], $en);
            preg_match('/FA_Desc:(.*)$/su', $match[3], $fa);

            $taxes[] = new Tax($match[1], (int) round((float) $match[2]), trim($en[1] ?? ''), trim($fa[1] ?? ''));
        }

        return $taxes;
    }
}
