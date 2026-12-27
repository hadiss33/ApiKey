<?php

namespace App\Services\Mcp\Weather;

/** مختصات مقصدهای پرتکرار. MET Norway نام شهر نمی‌گیرد؛ شهر تازه همین‌جا اضافه شود. */
class Cities
{
    /** [نام فارسی, نام انگلیسی, عرض, طول, منطقه‌ی زمانی (خالی = تهران)] */
    private const LIST = [
        ['تهران', 'Tehran', 35.69, 51.42], ['مشهد', 'Mashhad', 36.30, 59.60], ['اصفهان', 'Isfahan', 32.65, 51.67],
        ['شیراز', 'Shiraz', 29.59, 52.58], ['تبریز', 'Tabriz', 38.08, 46.29], ['کیش', 'Kish', 26.55, 53.99],
        ['قشم', 'Qeshm', 26.96, 56.27], ['بندرعباس', 'Bandar Abbas', 27.18, 56.27], ['اهواز', 'Ahvaz', 31.32, 48.67],
        ['آبادان', 'Abadan', 30.34, 48.30], ['کرمان', 'Kerman', 30.28, 57.08], ['کرمانشاه', 'Kermanshah', 34.31, 47.07],
        ['رشت', 'Rasht', 37.28, 49.58], ['ساری', 'Sari', 36.56, 53.06], ['رامسر', 'Ramsar', 36.90, 50.66],
        ['گرگان', 'Gorgan', 36.84, 54.43], ['ارومیه', 'Urmia', 37.55, 45.08], ['اردبیل', 'Ardabil', 38.25, 48.30],
        ['زنجان', 'Zanjan', 36.67, 48.49], ['همدان', 'Hamadan', 34.80, 48.51], ['سنندج', 'Sanandaj', 35.31, 46.99],
        ['خرم‌آباد', 'Khorramabad', 33.49, 48.36], ['ایلام', 'Ilam', 33.64, 46.42], ['قزوین', 'Qazvin', 36.28, 50.00],
        ['قم', 'Qom', 34.64, 50.88], ['کرج', 'Karaj', 35.84, 50.94], ['اراک', 'Arak', 34.09, 49.69],
        ['یزد', 'Yazd', 31.90, 54.37], ['زاهدان', 'Zahedan', 29.50, 60.86], ['چابهار', 'Chabahar', 25.29, 60.64],
        ['بوشهر', 'Bushehr', 28.92, 50.84], ['عسلویه', 'Asaluyeh', 27.48, 52.61], ['بیرجند', 'Birjand', 32.87, 59.22],
        ['بجنورد', 'Bojnurd', 37.47, 57.33], ['سمنان', 'Semnan', 35.58, 53.39], ['شهرکرد', 'Shahrekord', 32.33, 50.86],
        ['یاسوج', 'Yasuj', 30.67, 51.59], ['سبزوار', 'Sabzevar', 36.21, 57.68], ['دزفول', 'Dezful', 32.38, 48.40],
        ['استانبول', 'Istanbul', 41.01, 28.98, 'Europe/Istanbul'], ['آنتالیا', 'Antalya', 36.90, 30.71, 'Europe/Istanbul'],
        ['ازمیر', 'Izmir', 38.42, 27.14, 'Europe/Istanbul'], ['آنکارا', 'Ankara', 39.93, 32.86, 'Europe/Istanbul'],
        ['وان', 'Van', 38.50, 43.38, 'Europe/Istanbul'], ['دبی', 'Dubai', 25.20, 55.27, 'Asia/Dubai'],
        ['مسقط', 'Muscat', 23.59, 58.41, 'Asia/Muscat'], ['دوحه', 'Doha', 25.29, 51.53, 'Asia/Qatar'],
        ['نجف', 'Najaf', 32.00, 44.33, 'Asia/Baghdad'], ['کربلا', 'Karbala', 32.62, 44.02, 'Asia/Baghdad'],
        ['بغداد', 'Baghdad', 33.31, 44.36, 'Asia/Baghdad'], ['تفلیس', 'Tbilisi', 41.72, 44.79, 'Asia/Tbilisi'],
        ['باتومی', 'Batumi', 41.62, 41.64, 'Asia/Tbilisi'], ['ایروان', 'Yerevan', 40.18, 44.51, 'Asia/Yerevan'],
        ['باکو', 'Baku', 40.41, 49.87, 'Asia/Baku'], ['مسکو', 'Moscow', 55.76, 37.62, 'Europe/Moscow'],
        ['بانکوک', 'Bangkok', 13.76, 100.50, 'Asia/Bangkok'], ['پوکت', 'Phuket', 7.88, 98.39, 'Asia/Bangkok'],
        ['کوالالامپور', 'Kuala Lumpur', 3.14, 101.69, 'Asia/Kuala_Lumpur'],
    ];

    /** کد فرودگاه ← نام انگلیسی بالا (جستجوی پرواز با کد است) */
    private const AIRPORTS = [
        'THR' => 'Tehran', 'IKA' => 'Tehran', 'MHD' => 'Mashhad', 'IFN' => 'Isfahan', 'SYZ' => 'Shiraz', 'TBZ' => 'Tabriz',
        'KIH' => 'Kish', 'GSM' => 'Qeshm', 'BND' => 'Bandar Abbas', 'AWZ' => 'Ahvaz', 'ABD' => 'Abadan', 'KER' => 'Kerman',
        'KSH' => 'Kermanshah', 'RAS' => 'Rasht', 'SRY' => 'Sari', 'RZR' => 'Ramsar', 'GBT' => 'Gorgan', 'OMH' => 'Urmia',
        'ADU' => 'Ardabil', 'JWN' => 'Zanjan', 'HDM' => 'Hamadan', 'SDG' => 'Sanandaj', 'KHD' => 'Khorramabad', 'IIL' => 'Ilam',
        'GZW' => 'Qazvin', 'PYK' => 'Karaj', 'AJK' => 'Arak', 'AZD' => 'Yazd', 'ZAH' => 'Zahedan', 'ZBR' => 'Chabahar',
        'BUZ' => 'Bushehr', 'PGU' => 'Asaluyeh', 'XBJ' => 'Birjand', 'BJB' => 'Bojnurd', 'SNX' => 'Semnan', 'CQD' => 'Shahrekord',
        'YES' => 'Yasuj', 'AFZ' => 'Sabzevar', 'DEF' => 'Dezful',
        'IST' => 'Istanbul', 'SAW' => 'Istanbul', 'AYT' => 'Antalya', 'ADB' => 'Izmir', 'ESB' => 'Ankara', 'VAN' => 'Van',
        'DXB' => 'Dubai', 'MCT' => 'Muscat', 'DOH' => 'Doha', 'NJF' => 'Najaf', 'BGW' => 'Baghdad', 'TBS' => 'Tbilisi',
        'BUS' => 'Batumi', 'EVN' => 'Yerevan', 'GYD' => 'Baku', 'SVO' => 'Moscow', 'VKO' => 'Moscow', 'BKK' => 'Bangkok',
        'HKT' => 'Phuket', 'KUL' => 'Kuala Lumpur',
    ];

    /** @return array{lat: float, lon: float, timezone: string}|null */
    public static function find(string $name): ?array
    {
        $wanted = self::normalize(self::AIRPORTS[strtoupper($name)] ?? $name);

        foreach (self::LIST as $city) {
            if ($wanted === self::normalize($city[0]) || $wanted === self::normalize($city[1])) {
                return ['lat' => $city[2], 'lon' => $city[3], 'timezone' => $city[4] ?? 'Asia/Tehran'];
            }
        }

        return null;
    }

    private static function normalize(string $name): string
    {
        return str_replace(['ي', 'ك', 'آ', ' ', "\u{200C}"], ['ی', 'ک', 'ا', '', ''], mb_strtolower(trim($name)));
    }
}
