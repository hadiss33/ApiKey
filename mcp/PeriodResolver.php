<?php

namespace App\Services\Mcp;

use Carbon\Carbon;
use Morilog\Jalali\Jalalian;

/**
 * بازه‌ی زمانی حرف کاربر را سرور حساب می‌کند (روز، هفته، ماه، تاریخ دقیق) تا مدل حدس نزند و دوباره نپرسد.
 * خروجی: فهرست ['from' => Y-m-d, 'to' => Y-m-d, 'kind' => day|range] به میلادی.
 */
final class PeriodResolver
{
    private const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'ابان', 'اذر', 'دی', 'بهمن', 'اسفند'];

    private const WEEKDAYS = ['شنبه', 'یکشنبه', 'دوشنبه', 'سهشنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

    private const NUMBERS = ['یک' => 1, 'دو' => 2, 'سه' => 3, 'چهار' => 4, 'پنج' => 5, 'شش' => 6, 'هفت' => 7, 'هشت' => 8, 'نه' => 9, 'ده' => 10];

    private const PAST = '(?:پیش|قبل|گذشته)';

    private const NEXT = '(?:اینده|بعدی|بعد|دیگه|دیگر)';

    private const DATE = '((?:13|14|20)\d\d)[\/\-](\d{1,2})[\/\-](\d{1,2})';

    /** @return array<int, array{from: string, to: string, kind: string}> */
    public static function resolve(string $text, ?Carbon $now = null): array
    {
        $now ??= Carbon::now('Asia/Tehran');
        $today = Carbon::parse($now->toDateString());
        $t = self::normalize($text);

        // اولین دسته‌ای که چیزی پیدا کند برنده است (از دقیق به کلی)
        return self::explicitDates($t)
            ?: self::namedMonths($t, $today)
            ?: self::numberedMonth($t, $today)
            ?: self::relativeDays($t, $today)
            ?: self::weeks($t, $today)
            ?: self::relativeMonth($t, $today);
    }

    private static function normalize(string $text): string
    {
        $digits = [];

        foreach (['۰۱۲۳۴۵۶۷۸۹', '٠١٢٣٤٥٦٧٨٩'] as $set) {
            foreach (mb_str_split($set) as $i => $d) {
                $digits[$d] = (string) $i;
            }
        }

        $text = strtr($text, $digits + ['ي' => 'ی', 'ك' => 'ک', 'آ' => 'ا']);
        $text = preg_replace('/(?<!\p{L})(یک|دو|سه|چهار|پنج)[\s\x{200C}]*شنبه/u', '$1شنبه', $text);
        $text = preg_replace('/پس[\s\x{200C}]*فردا/u', 'پسفردا', $text);

        return preg_replace('/[\s\x{200C}]+/u', ' ', $text);
    }

    private static function explicitDates(string $t): array
    {
        preg_match_all('/' . self::DATE . '(?:\s*(?:تا|الی)\s*' . self::DATE . ')?/u', $t, $found, PREG_SET_ORDER);
        $out = [];

        foreach ($found as $m) {
            $from = self::date((int) $m[1], (int) $m[2], (int) $m[3]);
            $to = isset($m[4]) ? self::date((int) $m[4], (int) $m[5], (int) $m[6]) : $from;

            if ($from && $to && $from <= $to) {
                $out[] = self::period($from, $to);
            }
        }

        return $out;
    }

    /** «آبان و آذر 1405»، «10 دی»، «1 تا 15 آذر»، «تیر 2026» */
    private static function namedMonths(string $t, Carbon $today): array
    {
        $names = implode('|', self::MONTHS);
        $pattern = '/(?:(?<!\d)(\d{1,2})\s*(?:تا|الی)\s*)?(?:(?<!\d)(\d{1,2})\s*(?:ام |م )?)?(?<!\p{L})(' . $names . ')(?!\p{L})(?: ?ماه)?(?: ?سال)?(?: ?((?:13|14|20)\d\d))?/u';

        preg_match_all($pattern, $t, $found, PREG_SET_ORDER);

        preg_match_all('/(?<!\d)((?:13|14|20)\d\d)(?!\d)/', $t, $years);
        $onlyYear = count(array_unique($years[1])) === 1 ? (int) $years[1][0] : null;
        $out = [];

        foreach ($found as $m) {
            $month = array_search($m[3], self::MONTHS, true) + 1;
            $day = ($m[2] ?? '') !== '' ? (int) $m[2] : null;
            $year = ($m[4] ?? '') !== '' ? (int) $m[4] : $onlyYear;

            // «مهر» اسم هتل و آدم هم هست؛ بدون نشانه‌ی تاریخ، ماه حساب نمی‌شود
            if ($month === 7 && $day === null && $year === null && ! preg_match('/ماه|سود|زیان|فروش|گزارش/u', $t)) {
                continue;
            }

            if ($year !== null && $year > 2000) {
                // «تیر 2026» = تیرِ سال شمسی‌ای که در 2026 می‌افتد
                $year -= $month >= 11 ? 622 : 621;
            }

            $guessed = $year === null;
            $year ??= Jalalian::fromCarbon($today)->getYear();

            // ماهِ بدون سال و بدون روز که هنوز نرسیده، در گزارش یعنی پارسال
            if ($guessed && $day === null && self::jalali($year, $month, 1) > $today->toDateString()) {
                $year--;
            }

            $length = (new Jalalian($year, $month, 1))->getMonthDays();

            if ($day === null) {
                $out[] = self::period(self::jalali($year, $month, 1), self::jalali($year, $month, $length));
            } elseif ($day >= 1 && $day <= $length) {
                $first = ($m[1] ?? '') !== '' ? max(1, min((int) $m[1], $day)) : $day;
                $out[] = self::period(self::jalali($year, $month, $first), self::jalali($year, $month, $day));
            }
        }

        return $out;
    }

    /** «ماه 6 ام سال 2026» = ژوئن؛ «ماه 6 سال 1405» = شهریور */
    private static function numberedMonth(string $t, Carbon $today): array
    {
        if (! preg_match('/ماه (\d{1,2})(?!\d)(?! ?(?:روز|شب))(?: ?(?:ام|م)(?!\p{L}))?(?: ?سال)?(?: ?((?:13|14|20)\d\d))?/u', $t, $m)) {
            return [];
        }

        $month = (int) $m[1];

        if ($month < 1 || $month > 12) {
            return [];
        }

        $year = isset($m[2]) ? (int) $m[2] : Jalalian::fromCarbon($today)->getYear();

        if ($year > 2000) {
            $first = Carbon::create($year, $month, 1);

            return [self::period($first->toDateString(), $first->copy()->endOfMonth()->toDateString())];
        }

        return [self::jalaliMonth($year, $month)];
    }

    private static function relativeDays(string $t, Carbon $today): array
    {
        $count = '(\d{1,3}|' . implode('|', array_keys(self::NUMBERS)) . ')';

        if (preg_match('/(?<![\p{L}\d])' . $count . ' ?روز(?:ه|ی)? (?:(' . self::PAST . '|اخیر)|' . self::NEXT . ')(?!\p{L})/u', $t, $m)) {
            $n = self::NUMBERS[$m[1]] ?? (int) $m[1];
            $word = $m[2] ?? '';

            if ($word === '') {
                return [self::day($today->copy()->addDays($n))];
            }

            if ($word === 'اخیر' || $word === 'گذشته') {
                return [self::period($today->copy()->subDays(max(0, $n - 1))->toDateString(), $today->toDateString())];
            }

            return [self::day($today->copy()->subDays($n))];
        }

        $out = [];

        foreach (['دیروز' => -1, 'امروز' => 0, 'فردا' => 1, 'پسفردا' => 2] as $word => $offset) {
            if (preg_match('/(?<!\p{L})' . $word . '(?!\p{L})/u', $t)) {
                $out[] = self::day($today->copy()->addDays($offset));
            }
        }

        return $out;
    }

    private static function weeks(string $t, Carbon $today): array
    {
        // هفته از شنبه شروع می‌شود (در Carbon یکشنبه = 0)
        $start = $today->copy()->subDays(($today->dayOfWeek + 1) % 7);

        $offset = match (true) {
            (bool) preg_match('/هفته ?(?:ی )?' . self::PAST . '/u', $t) => -1,
            (bool) preg_match('/هفته ?(?:ی )?' . self::NEXT . '/u', $t) => 1,
            (bool) preg_match('/(?:این|همین) هفته|هفته ?(?:ی )?(?:جاری|فعلی)/u', $t) => 0,
            default => null,
        };

        preg_match_all('/(?<!\p{L})((?:یک|دو|سه|چهار|پنج)?شنبه|جمعه)(?!\p{L})/u', $t, $found);

        if (count($found[1]) === 1) {
            $index = array_search($found[1][0], self::WEEKDAYS, true);
            $day = $start->copy()->addWeeks($offset ?? 0)->addDays($index);

            // فقط «دوشنبه» یعنی دوشنبه‌ی پیش رو
            if ($offset === null && $day->lt($today)) {
                $day->addWeek();
            }

            if (preg_match('/تا (?:اخر|پایان) (?:ی )?هفته/u', $t)) {
                $friday = $day->copy()->addDays(6 - ($day->dayOfWeek + 1) % 7);

                return [self::period($day->toDateString(), $friday->toDateString())];
            }

            return [self::day($day)];
        }

        if ($offset === null) {
            return [];
        }

        $first = $start->copy()->addWeeks($offset);

        return [self::period($first->toDateString(), $first->copy()->addDays(6)->toDateString())];
    }

    private static function relativeMonth(string $t, Carbon $today): array
    {
        $offset = match (true) {
            (bool) preg_match('/(?:این|همین) ماه|ماه (?:جاری|فعلی)/u', $t) => 0,
            (bool) preg_match('/(?<!\p{L})ماه ?(?:ی )?' . self::PAST . '/u', $t) => -1,
            (bool) preg_match('/(?<!\p{L})ماه ?(?:ی )?(?:اینده|بعدی|بعد)/u', $t) => 1,
            default => null,
        };

        if ($offset === null) {
            return [];
        }

        $now = Jalalian::fromCarbon($today);
        $index = $now->getYear() * 12 + $now->getMonth() - 1 + $offset;

        return [self::jalaliMonth(intdiv($index, 12), $index % 12 + 1)];
    }

    private static function date(int $y, int $m, int $d): ?string
    {
        if ($m < 1 || $m > 12 || $d < 1) {
            return null;
        }

        if ($y > 2000) {
            return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
        }

        return $d <= (new Jalalian($y, $m, 1))->getMonthDays() ? self::jalali($y, $m, $d) : null;
    }

    private static function jalali(int $y, int $m, int $d): string
    {
        return (new Jalalian($y, $m, $d))->toCarbon()->toDateString();
    }

    private static function jalaliMonth(int $y, int $m): array
    {
        return self::period(self::jalali($y, $m, 1), self::jalali($y, $m, (new Jalalian($y, $m, 1))->getMonthDays()));
    }

    private static function day(Carbon $d): array
    {
        return self::period($d->toDateString(), $d->toDateString());
    }

    private static function period(string $from, string $to): array
    {
        return ['from' => $from, 'to' => $to, 'kind' => $from === $to ? 'day' : 'range'];
    }
}
