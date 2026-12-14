<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Testing;

/**
 * حالت تست «موقت» نیرا (کنسول: nira_check ← test-on | test-off | test-log).
 * روشن = هر درخواست و پاسخ نیرا در storage/logs/nira-test.log ثبت می‌شود (بدون نام کاربری/رمز)، تا زمان انقضا.
 * رفتار خرید/استرداد هیچ تغییری نمی‌کند. ⚠️ فایل شامل اطلاعات مسافر است؛ بعد از تست پاک شود (test-off).
 */
final class NiraTestMode
{
    private const MAX_BODY = 8000;

    private const MAX_FILE = 5_000_000;

    public static function on(int $minutes): void
    {
        file_put_contents(self::flag(), (string) (time() + max(1, $minutes) * 60));
    }

    public static function off(): void
    {
        foreach ([self::flag(), self::log()] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public static function active(): bool
    {
        $path = self::flag();
        clearstatcache(true, $path);

        return is_file($path) && time() < (int) file_get_contents($path);
    }

    /** @param  \Closure(string): string  $redact  حذف نام کاربری/رمز از متن */
    public static function record(string $method, string $verb, string $url, array $params, ?int $status, string $body, float $started, \Closure $redact): void
    {
        try {
            if (! self::active() || (is_file(self::log()) && filesize(self::log()) > self::MAX_FILE)) {
                return;
            }
            unset($params['OfficeUser'], $params['OfficePass']);
            $line = json_encode([
                'at' => date('H:i:s'),
                'method' => $method,
                'http' => $verb,
                'url' => $redact($url),
                'params' => $params,
                'status' => $status,
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'response' => mb_substr(mb_scrub($redact($body), 'UTF-8'), 0, self::MAX_BODY),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            file_put_contents(self::log(), $line . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // ثبت تست هرگز روند خرید را خراب نمی‌کند
        }
    }

    /** @return list<string>  آخرین ردیف‌ها */
    public static function tail(int $limit): array
    {
        return is_file(self::log()) ? array_slice(file(self::log(), FILE_IGNORE_NEW_LINES), -max(1, $limit)) : [];
    }

    private static function flag(): string
    {
        return storage_path('app/nira-test.until');
    }

    private static function log(): string
    {
        return storage_path('logs/nira-test.log');
    }
}
