<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers;

final class Value
{
    /** مبلغ: «7655000»، «495000.0»، «1,057,000»؛ غیرعدد ⇒ null */
    public static function money(mixed $value): ?int
    {
        $value = str_replace([',', ' '], '', self::string($value));

        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    public static function string(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @return list<array> فقط اعضای آرایه‌ای */
    public static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
