<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers;

use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Data\Penalty;

final class PenaltyParser
{
    public static function parse(array $data): ?Penalty
    {
        $row = $data['NRSPenalty'] ?? $data['NRSPenaltyNow'] ?? null;
        if (! is_array($row)) {
            return null;
        }
        $penalty = Value::money($row['PENALTY'] ?? null);
        $amount = Value::money($row['RefundedAmount'] ?? null);
        $legs = Value::rows($row['Legs'] ?? null);
        if ($penalty === null || $amount === null || $legs === []) {
            return null;
        }

        $taxes = [];
        foreach (Value::rows($row['RefundedTaxes'] ?? null) as $tax) {
            $code = Value::string($tax['TaxType'] ?? null);
            if ($code !== '') {
                $taxes[$code] = ($taxes[$code] ?? 0) + (Value::money($tax['TaxAmount'] ?? null) ?? 0);
            }
        }

        $fare = 0;
        $percent = 0;
        $cancelled = true;
        foreach ($legs as $leg) {
            $fare += Value::money($leg['RefundedFare'] ?? null) ?? 0;
            $percent = max($percent, (int) Value::string($leg['AM'] ?? null));
            // متن خود نیرا: «SEGMENT CANCELLED ON: …» وقتی صندلی آزاد شده است؛ رفت‌وبرگشت فقط وقتی همه‌ی مسیرها آزاد باشند
            $cancelled = $cancelled && str_contains(
                (string) preg_replace('/\s+/', ' ', Value::string($leg['Cancellation'] ?? null)),
                'SEGMENT CANCELLED ON',
            );
        }

        return new Penalty($penalty, $fare, $amount, $taxes, $percent, $cancelled);
    }
}
