<?php

namespace App\Services\Mcp\Assistant;

use App\Services\Mcp\PeriodResolver;
use Carbon\Carbon;

/**
 * درخواست پرواز را از حرف کاربر درمی‌آورد (مسیر و روزها) تا سرور خودش جستجو کند
 * و مدل نتواند بدون جستجو بگوید «پرواز هست/نیست».
 */
final class FlightRequest
{
    private const MAX_DAYS = 7;

    private const CITIES = [
        'تهران' => 'THR',
        'مشهد' => 'MHD',
        'اصفهان' => 'IFN',
        'شیراز' => 'SYZ',
        'تبریز' => 'TBZ',
        'کیش' => 'KIH',
        'قشم' => 'GSM',
        'بندرعباس' => 'BND',
        'بندر عباس' => 'BND',
        'اهواز' => 'AWZ',
        'ابادان' => 'ABD',
        'کرمان' => 'KER',
        'کرمانشاه' => 'KSH',
        'رشت' => 'RAS',
        'ساری' => 'SRY',
        'ارومیه' => 'OMH',
        'اردبیل' => 'ADU',
        'یزد' => 'AZD',
        'زاهدان' => 'ZAH',
        'چابهار' => 'ZBR',
        'بوشهر' => 'BUZ',
        'استانبول' => 'IST',
        'دبی' => 'DXB',
        'نجف' => 'NJF',
    ];

    /**
     * @param array<int, array{role: string, content: string}> $history
     * @return array{origin: string, destination: string, days: string[]}|null
     */
    public static function from(array $history, ?Carbon $now = null): ?array
    {
        $now ??= Carbon::now('Asia/Tehran');
        $users = [];

        foreach ($history as $message) {
            // متن‌های بلندِ «نقش تو …» درخواست کاربر نیستند
            if ($message['role'] === 'user' && mb_strlen($message['content']) <= 300) {
                $users[] = str_replace(['ي', 'ك', 'آ'], ['ی', 'ک', 'ا'], $message['content']);
            }
        }

        $users = array_reverse($users);
        $last = $users[0] ?? '';

        // آخرین موضوعی که کاربر اسم برده باید پرواز باشد
        foreach ($users as $text) {
            if (preg_match('/سود|زیان|عملکرد|فروش|هتل/u', $text)) {
                return null;
            }

            if (preg_match('/پرواز|بلیط|بلیت/u', $text) || self::route($text)) {
                break;
            }
        }

        $route = null;

        foreach ($users as $text) {
            if ($route = self::route($text)) {
                break;
            }
        }

        $periods = PeriodResolver::resolve($last, $now);

        // «تو اون هفته»، «هر روزی هست»، «کل هفته»: هفته‌ی همان تاریخی که قبلاً گفته شده
        if (preg_match('/(?:اون|همون|کل) ?هفته|هر روز/u', $last)) {
            foreach (array_slice($users, 1) as $text) {
                if ($earlier = PeriodResolver::resolve($text, $now)) {
                    $first = Carbon::parse($earlier[0]['from']);
                    $first->subDays(($first->dayOfWeek + 1) % 7);
                    $periods = [['from' => $first->toDateString(), 'to' => $first->copy()->addDays(6)->toDateString()]];

                    break;
                }
            }
        }

        if (! $route || count($periods) !== 1) {
            return null;
        }

        $days = [];
        $day = Carbon::parse(max($periods[0]['from'], $now->toDateString()));

        while ($day->toDateString() <= $periods[0]['to'] && count($days) <= self::MAX_DAYS) {
            $days[] = $day->toDateString();
            $day->addDay();
        }

        // بازه‌ی خالی (گذشته) یا بلندتر از یک هفته به مدل سپرده می‌شود
        return $days && count($days) <= self::MAX_DAYS ? ['origin' => $route[0], 'destination' => $route[1], 'days' => $days] : null;
    }

    /** @return array{0: string, 1: string}|null */
    private static function route(string $text): ?array
    {
        $names = implode('|', array_keys(self::CITIES));
        preg_match_all('/(?<!\p{L})(از )?(' . $names . ')(?!\p{L})/u', $text, $found, PREG_SET_ORDER);

        if (count($found) !== 2) {
            return null;
        }

        // «به مشهد از اصفهان» هم درست خوانده شود
        if ($found[1][1] !== '') {
            $found = array_reverse($found);
        }

        return [self::CITIES[$found[0][2]], self::CITIES[$found[1][2]]];
    }
}
