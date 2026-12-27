<?php

namespace App\Services\Mcp\Weather;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * https://api.met.no — رایگان و بدون کلید، استفاده‌ی تجاری مجاز (CC BY 4.0، ذکر منبع لازم است).
 * شرط سرویس: User-Agent شناسا و کش‌کردن پاسخ.
 */
class MetNorwayProvider implements WeatherProvider
{
    public function forecast(string $city, string $from, string $to): array
    {
        $place = Cities::find($city);

        if (! $place) {
            return [];
        }

        return array_values(array_filter(
            $this->days($place),
            fn (array $day) => $day['date'] >= $from && $day['date'] <= $to,
        ));
    }

    private function days(array $place): array
    {
        $key = "mcp:weather:{$place['lat']},{$place['lon']}";

        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $series = Http::timeout((int) config('mcp.weather.timeout'))
            ->withUserAgent((string) (config('mcp.weather.user_agent') ?: 'erp-backend/1.0 ' . config('app.url')))
            ->acceptJson()
            ->get((string) config('mcp.weather.url'), ['lat' => $place['lat'], 'lon' => $place['lon']])
            ->throw()
            ->json('properties.timeseries') ?? [];

        $byDate = [];

        foreach ($series as $point) {
            $date = Carbon::parse($point['time'])->setTimezone($place['timezone'])->toDateString();
            $data = $point['data'];
            // نقطه‌های ساعتی بازه‌ی ۱ ساعته دارند و نقطه‌های دورتر ۶ ساعته؛ فقط یکی جمع می‌شود
            $next = $data['next_1_hours'] ?? $data['next_6_hours'] ?? [];

            $byDate[$date]['temps'][] = $data['instant']['details']['air_temperature'];
            $byDate[$date]['rain'][] = $next['details']['precipitation_amount'] ?? 0;
            $byDate[$date]['conditions'][] = $this->condition($next['summary']['symbol_code'] ?? '');
        }

        $days = [];

        foreach ($byDate as $date => $day) {
            $days[] = [
                'date' => $date,
                'condition' => $this->worst($day['conditions']),
                'max_c' => max($day['temps']),
                'min_c' => min($day['temps']),
                'rain_mm' => round(array_sum($day['rain']), 1),
            ];
        }

        Cache::put($key, $days, 3600);

        return $days;
    }

    private function condition(string $symbol): string
    {
        return match (true) {
            str_contains($symbol, 'thunder') => 'thunderstorm',
            str_contains($symbol, 'snow'), str_contains($symbol, 'sleet') => 'snow',
            str_contains($symbol, 'rain') => 'rain',
            $symbol === 'fog' => 'fog',
            str_contains($symbol, 'cloud') => 'cloudy',
            str_starts_with($symbol, 'clearsky'), str_starts_with($symbol, 'fair') => 'clear',
            default => 'unknown',
        };
    }

    /** بدترین وضعیت روز */
    private function worst(array $conditions): string
    {
        foreach (['thunderstorm', 'snow', 'rain', 'fog', 'cloudy', 'clear'] as $condition) {
            if (in_array($condition, $conditions, true)) {
                return $condition;
            }
        }

        return 'unknown';
    }
}
