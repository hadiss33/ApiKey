<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2;

use App\Models\Official\Panel\ApplicationInterface;
use App\Services\OTA\Cache\Infrastructure\Persistence\AccountRepository;

/**
 * یک حساب نیرا (یک ردیف application_interface). رمز فقط در حافظه است و هرگز چاپ/لاگ نمی‌شود.
 * ws1 = ستون url (خواندن)، ws2 = data.url (رزرو/صدور/کنسل).
 */
final class NiraAccount
{
    public function __construct(
        public readonly int $id,
        public readonly int $branch,
        public readonly string $airline,
        public readonly string $ws1,
        public readonly ?string $ws2,
        private readonly string $username,
        #[\SensitiveParameter]
        private readonly string $password,
    ) {
    }

    public static function fromModel(ApplicationInterface $row): ?self
    {
        $airline = AccountRepository::iata($row);
        if ($airline === null || ! $row->url) {
            return null;
        }
        $data = is_string($row->data) ? json_decode($row->data, true) : $row->data;

        return new self(
            (int) $row->id,
            (int) $row->branch,
            $airline,
            rtrim((string) $row->url, '/'),
            empty($data['url']) ? null : rtrim((string) $data['url'], '/'),
            (string) $row->username,
            (string) $row->password,
        );
    }

    /** @return array{OfficeUser:string, OfficePass:string} */
    public function credentials(): array
    {
        return ['OfficeUser' => $this->username, 'OfficePass' => $this->password];
    }

    /** متن بدون نام کاربری/رمز (پیام خطای اتصال آدرس کامل را با پارامترها دارد) */
    public function redact(string $text): string
    {
        foreach ([$this->password, $this->username] as $secret) {
            if ($secret !== '') {
                $text = str_replace([$secret, rawurlencode($secret), urlencode($secret)], '***', $text);
            }
        }

        return $text;
    }

    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'branch' => $this->branch, 'airline' => $this->airline];
    }
}
