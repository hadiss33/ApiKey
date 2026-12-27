<?php

namespace App\Services\Mcp;

use Illuminate\Support\Carbon;
use Morilog\Jalali\Jalalian;

/** تاریخ‌ها را سرور حساب می‌کند تا مدل حدس نزند. */
final class DateContext
{
    public static function text(): string
    {
        $today = Carbon::now('Asia/Tehran')->startOfDay();
        $next = $today->copy()->next(Carbon::SATURDAY);
        $show = fn(Carbon $d) => $d->toDateString() . ' (Jalali ' . Jalalian::fromCarbon($d)->format('Y-m-d') . ')';
        $week = fn(Carbon $start) => $show($start) . ' to ' . $show($start->copy()->addDays(6));

        return 'Today is ' . $today->format('l') . ' ' . $show($today)
            . '. Weeks start on Saturday. Last week: ' . $week($next->copy()->subWeeks(2))
            . '. This week: ' . $week($next->copy()->subWeek())
            . '. Next week: ' . $week($next) . '.'
            . "\n" . self::days($today, $next);
    }

    /**
     * «دوشنبه‌ی هفته‌ی آینده» را خود سرور حساب می‌کند.
     * null = روز هفته‌ای نیامده، بیش از یکی آمده، یا درباره‌ی گذشته است؛ در این حالت تصمیم با مدل است.
     */
    public static function resolve(string $text): ?string
    {
        $text = str_replace(['ي', 'آ'], ['ی', 'ا'], $text);
        // «سه شنبه» و «پنج‌شنبه» یک کلمه شوند تا با «شنبه» اشتباه نشوند
        $text = preg_replace('/(یک|دو|سه|چهار|پنج)[\s\x{200C}]*شنبه/u', '$1شنبه', $text);
        $text = str_replace("\u{200C}", ' ', $text);

        preg_match_all('/(?<!\p{L})((?:یک|دو|سه|چهار|پنج)?شنبه|جمعه)(?!\p{L})/u', $text, $found);

        if (count($found[1]) !== 1 || preg_match('/هفته\s*(ی\s*)?(پیش|قبل|گذشته)/u', $text)) {
            return null;
        }

        $index = array_search($found[1][0], ['شنبه', 'یکشنبه', 'دوشنبه', 'سهشنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'], true);
        $today = Carbon::now('Asia/Tehran')->startOfDay();
        $nextSaturday = $today->copy()->next(Carbon::SATURDAY);

        if (preg_match('/هفته\s*(ی\s*)?(اینده|بعد|دیگه|دیگر)/u', $text)) {
            return $nextSaturday->addDays($index)->toDateString();
        }

        $day = $nextSaturday->subWeek()->addDays($index);

        if ($day->lt($today)) {
            // «این هفته» و روزی که گذشته: حدس نمی‌زنیم
            if (preg_match('/(این|همین)\s*هفته/u', $text)) {
                return null;
            }

            $day->addWeek();
        }

        return $day->toDateString();
    }

    /** مدل روز هفته را خودش حساب نکند؛ تاریخ هر روز آماده داده می‌شود. */
    private static function days(Carbon $today, Carbon $nextSaturday): string
    {
        $names = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
        $lines = ['Use this table for any weekday. Never calculate dates yourself.'];

        foreach (['THIS week (این هفته)' => $nextSaturday->copy()->subWeek(), 'NEXT week (هفته آینده، هفته بعد، هفته دیگه)' => $nextSaturday] as $label => $start) {
            $lines[] = $label . ':';

            foreach ($names as $i => $name) {
                $day = $start->copy()->addDays($i);
                $mark = $day->lt($today) ? ' (past)' : ($day->equalTo($today) ? ' (today)' : '');
                $lines[] = $name . ' = ' . $day->toDateString() . ' = ' . Jalalian::fromCarbon($day)->format('Y-m-d') . $mark;
            }
        }

        return implode("\n", $lines);
    }

    public static function months(): string
    {
        $year = Jalalian::now()->getYear();
        $lines = [];

        foreach ([$year - 1, $year] as $y) {
            for ($m = 1; $m <= 12; $m++) {
                $first = new Jalalian($y, $m, 1);
                $start = $first->toCarbon();
                $end = $start->copy()->addDays($first->getMonthDays() - 1);
                $lines[] = sprintf('%d-%02d=%s..%s', $y, $m, $start->toDateString(), $end->toDateString());
            }
        }

        return 'Jalali months as Gregorian ranges (01=Farvardin): ' . implode(', ', $lines);
    }
}
