<?php

namespace App\Services\Mcp\Weather;

/** سرویس آب‌وهوا پشت این واسط است تا قابل تعویض باشد. */
interface WeatherProvider
{
    /**
     * @return array<int, array{date: string, condition: string, max_c: float, min_c: float, rain_mm: float}>
     *         آرایه‌ی خالی = شهر پیدا نشد
     * @throws \Illuminate\Http\Client\RequestException|\Illuminate\Http\Client\ConnectionException
     */
    public function forecast(string $city, string $from, string $to): array;
}
