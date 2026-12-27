<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\Weather\WeatherProvider;

/**
 * قانون: کنار هر جواب پرواز و اقامتگاه، هوای مقصد هم داده شود. سرور خودش آن را به نتیجه می‌چسباند
 * تا به تصمیم مدل وابسته نباشد. آب‌وهوا فرعی است: خاموش بودن یا خطای آن جستجو را خراب نمی‌کند.
 */
class DestinationWeather
{
    public function __construct(private readonly WeatherProvider $weather) {}

    /** @return array{city: string, days: array, source: string}|null */
    public function for(string $place, string $from, ?string $to = null): ?array
    {
        if (! config('mcp.weather.enabled')) {
            return null;
        }

        try {
            $days = $this->weather->forecast($place, $from, $to ?? $from);
        } catch (\Throwable $e) {
            logger()->warning('MCP weather request failed', ['error' => class_basename($e)]);

            return null;
        }

        return $days ? ['city' => $place, 'days' => $days, 'source' => 'MET Norway (CC BY 4.0)'] : null;
    }
}
