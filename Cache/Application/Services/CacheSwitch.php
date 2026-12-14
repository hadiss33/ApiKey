<?php

namespace App\Services\OTA\Cache\Application\Services;

/**
 * کلید روشن/خاموش کل کش پرواز بدون دیپلوی (کنسول: ota_cache ← 1 | 0). خاموش = همان روند قبل از کش.
 * فایل در storage (بیرون از ایمیج و مشترک بین وب، ورکر صف و کرون): وجود فایل = خاموش.
 */
final class CacheSwitch
{
    public static function isOn(): bool
    {
        $path = self::path();
        clearstatcache(true, $path); // ورکر طولانی‌عمر نتیجه‌ی قدیمی را نگه ندارد

        return ! is_file($path);
    }

    public static function set(bool $on): void
    {
        $path = self::path();
        if (! $on) {
            file_put_contents($path, now()->toDateTimeString());
        } elseif (is_file($path)) {
            unlink($path);
        }
        clearstatcache(true, $path);
    }

    private static function path(): string
    {
        return storage_path('app/ota-cache.off');
    }
}
