<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Services\OTA\Cache\Application\Contracts\SupplierFeed;

/** Feedهای ثبت‌شده (فعلاً نیرا؛ سپهر و راویس در مرحله‌های بعد) و روشن/خاموش بودن هر کدام از config. */
final class FeedRegistry
{
    /** @var array<string, SupplierFeed> */
    private array $feeds = [];

    /** @param  iterable<SupplierFeed>  $feeds */
    public function __construct(iterable $feeds)
    {
        foreach ($feeds as $feed) {
            $this->feeds[$feed->service()] = $feed;
        }
    }

    public function get(string $service): ?SupplierFeed
    {
        return $this->feeds[$service] ?? null;
    }

    public function enabled(string $service): bool
    {
        return isset($this->feeds[$service]) && CacheSwitch::isOn() && (bool) config("ota_cache.suppliers.{$service}.enabled", false);
    }

    /** @return list<string> */
    public function enabledServices(): array
    {
        return array_values(array_filter(array_keys($this->feeds), fn (string $s) => $this->enabled($s)));
    }
}
