<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Carbon;

/**
 * ستون تاریخ (بدون ساعت): خواندن = Carbon اول روز، نوشتن = فقط Y-m-d.
 * cast پیش‌فرض date لاراول «Y-m-d 00:00:00» می‌نویسد و جستجوی where(col, 'Y-m-d') در پایگاه‌هایی که DATE ندارند جا می‌ماند.
 */
final class DateOnly implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->startOfDay();
    }

    public function set($model, string $key, $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return ($value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->toDateString();
    }
}
