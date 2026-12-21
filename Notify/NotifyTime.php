<?php

namespace App\Services\Notify;

use Carbon\CarbonInterface;

/** روزها به‌صورت بیت‌مسک (شنبه = ۱ ... جمعه = ۶۴) و ساعت به وقت تهران. */
final class NotifyTime
{
    public const ZONE = 'Asia/Tehran';

    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    public const ALL_DAYS = 127;

    public static function toMask(array $days): int
    {
        $mask = 0;

        foreach (self::DAYS as $bit => $day) {
            if (in_array($day, $days, true)) {
                $mask |= 1 << $bit;
            }
        }

        return $mask;
    }

    /** @return array<int, string> */
    public static function toDays(int $mask): array
    {
        $days = [];

        foreach (self::DAYS as $bit => $day) {
            if ($mask & (1 << $bit)) {
                $days[] = $day;
            }
        }

        return $days;
    }

    public static function todayBit(CarbonInterface $now): int
    {
        // Carbon: 0 = یکشنبه؛ شنبه باید بیت صفر باشد
        return 1 << (($now->dayOfWeek + 1) % 7);
    }

    /** اگر ساعت امروز گذشته، امروز «ارسال‌شده» حساب می‌شود تا فعال‌سازی یا تغییر ساعت فوراً پیام نفرستد */
    public static function passedToday(string $atTime): ?string
    {
        $now = now(self::ZONE);

        return $now->format('H:i') >= $atTime ? $now->toDateString() : null;
    }
}
