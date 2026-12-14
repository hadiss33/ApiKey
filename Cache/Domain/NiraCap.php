<?php

namespace App\Services\OTA\Cache\Domain;

/**
 * تفسیر Cap کلاس نیرا طبق مستند NRS: حرف آخر A = بیش از ۹ صندلی، X = لغو، C = پر، رقم = همان تعداد؛ «0» = بدون صندلی (پر).
 * همان قاعده‌ی mapper NiraApi (که «0» را هم از 2026-12-08 «پر» می‌داند). خالص، بدون Laravel.
 */
final class NiraCap
{
    public const OPEN = 'open';
    public const FULL = 'full';
    public const CANCELLED = 'cancelled';

    /** @return array{status:string, seats:int|null} */
    public static function parse(string $cap): array
    {
        $last = substr(trim($cap), -1);

        return match (true) {
            $last === 'A' => ['status' => self::OPEN, 'seats' => 9],
            $last === 'X' => ['status' => self::CANCELLED, 'seats' => null],
            $last === 'C', $last === '0' => ['status' => self::FULL, 'seats' => null],
            ctype_digit($last) => ['status' => self::OPEN, 'seats' => (int) $last],
            // ناشناخته: mapper آن را قابل رزرو نشان می‌دهد؛ تعداد نامعلوم
            default => ['status' => self::OPEN, 'seats' => null],
        };
    }
}
