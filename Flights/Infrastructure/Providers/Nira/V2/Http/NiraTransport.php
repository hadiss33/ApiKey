<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Http;

use App\Services\OTA\Cache\Infrastructure\Feeds\Nira\NiraClient;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraError;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Errors\NiraException;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\NiraAccount;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Testing\NiraTestMode;
use Illuminate\Http\Client\Factory;
use Throwable;

/** ارسال به نیرا: WS1 خواندن (GET)، WS2 رزرو (POST) و بقیه‌ی دستورها (GET). */
final class NiraTransport
{
    public function __construct(
        private readonly Factory $http,
        private readonly int $connectTimeout = 5,
        private readonly int $timeout = 30,
    ) {
    }

    /** @return string بدنه‌ی خام پاسخ */
    public function read(NiraAccount $account, string $method, array $params, ?int $timeout = null): string
    {
        return $this->send($account, $account->ws1, $method, $params, false, $timeout);
    }

    /** دستور WS2 با GET (CancelPNRJS، ...) */
    public function command(NiraAccount $account, string $method, array $params, ?int $timeout = null): string
    {
        return $this->send($account, $this->ws2($account, $method), $method, $params, false, $timeout);
    }

    /** Reserve طبق مستند فقط POST */
    public function submit(NiraAccount $account, string $method, array $params, ?int $timeout = null): string
    {
        return $this->send($account, $this->ws2($account, $method), $method, $params, true, $timeout);
    }

    private function ws2(NiraAccount $account, string $method): string
    {
        return $account->ws2 ?? throw new NiraException(NiraError::InvalidAccount, $method, 'data.url (WS2) is empty');
    }

    private function send(NiraAccount $account, string $base, string $method, array $params, bool $post, ?int $timeout): string
    {
        $started = microtime(true);
        $sent = $params;
        $verb = $post ? 'POST' : 'GET';
        $redact = fn (string $text): string => $account->redact($text);

        try {
            $request = $this->http
                ->connectTimeout($this->connectTimeout)
                ->timeout($timeout ?? $this->timeout);
            $url = $base . '/' . $method;
            $params = $account->credentials() + $params;
            $response = $post ? $request->asForm()->post($url, $params) : $request->get($url, $params);
        } catch (Throwable $e) {
            NiraTestMode::record($method, $verb, $base . '/' . $method, $sent, null, $e->getMessage(), $started, $redact);
            throw new NiraException(NiraError::Transport, $method, mb_substr($account->redact($e->getMessage()), 0, 500));
        }
        NiraTestMode::record($method, $verb, $url, $sent, $response->status(), $response->body(), $started, $redact);

        if (! $response->successful()) {
            throw new NiraException(NiraError::Transport, $method, 'HTTP ' . $response->status());
        }

        return $response->body();
    }

    /** JSON نیرا (گاهی CP1256، گاهی با متن اضافه بعد از آخرین «}») */
    public static function decode(string $body): array
    {
        // نیرا داخل رشته‌های JSON خط جدید خام می‌گذارد؛ اگر به فاصله تبدیل نشود fallback متن فارسی را می‌ریزد
        $body = (string) preg_replace('/[\x00-\x1F]+/', ' ', $body);
        $data = NiraClient::decode($body);
        if ($data === [] && ($end = strrpos($body, '}')) !== false) {
            $data = NiraClient::decode(substr($body, 0, $end + 1));
        }

        return $data;
    }

    /**
     * پاسخی که کلید مورد انتظار را ندارد ⇒ خطا. متن خطای نیرا هرجا باشد (Error/Desc/Response یا متن ساده) پیدا می‌شود.
     */
    public static function failure(NiraAccount $account, string $method, string $body, array $data): NiraException
    {
        $messages = [];
        array_walk_recursive($data, function ($value, $key) use (&$messages) {
            if (is_string($value) && in_array(strtolower((string) $key), ['error', 'desc', 'response', 'message'], true)) {
                $messages[] = $value;
            }
        });

        $text = $messages !== [] ? implode(' | ', $messages) : ($data === [] ? mb_scrub(strip_tags($body), 'UTF-8') : '');
        $text = trim($text);
        $error = NiraError::fromMessage($text); // تشخیص روی متن اصلی؛ پاک‌سازی رمز بعد از آن
        $text = mb_substr($account->redact($text), 0, 500);

        if ($error === NiraError::Unknown && $messages === []) {
            $error = NiraError::UnexpectedResponse;
        }

        return new NiraException($error, $method, $text);
    }
}
