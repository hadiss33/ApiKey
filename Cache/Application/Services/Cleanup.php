<?php

namespace App\Services\OTA\Cache\Application\Services;

use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFare;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheFlight;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\CacheSlot;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\RouteStat;
use App\Services\OTA\Cache\Infrastructure\Persistence\Models\SyncRun;

/**
 * پاکسازی شبانه (۰۰:۰۰ تهران): پرواز/کلاس/slot تاریخ‌های گذشته (حساب غیرفعال هم)، sync_runs بالای ۳ روز، route_stats بالای ۱ سال.
 * کلیدهای Redis خودشان TTL «تا پایان روز پرواز» دارند. حذف در دسته‌های کوچک تا جدول قفل طولانی نگیرد.
 */
final class Cleanup
{
    private const CHUNK = 2000;

    /** @return array<string, int> */
    public function run(): array
    {
        $today = now()->toDateString();
        $done = ['fares' => 0, 'flights' => 0, 'slots' => 0, 'sync_runs' => 0, 'route_stats' => 0];

        do {
            $ids = CacheFlight::query()->where('departure_date', '<', $today)->limit(self::CHUNK)->pluck('id');
            if ($ids->isNotEmpty()) {
                $done['fares'] += CacheFare::query()->whereIn('flight_id', $ids)->delete();
                $done['flights'] += CacheFlight::query()->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === self::CHUNK);

        $done['slots'] = $this->deleteInChunks(fn () => CacheSlot::query()->where('departure_date', '<', $today));

        $runsBefore = now()->subDays((int) config('ota_cache.retention.sync_runs_days', 3));
        $done['sync_runs'] = $this->deleteInChunks(fn () => SyncRun::query()->where('created_at', '<', $runsBefore));

        $statsBefore = now()->subDays((int) config('ota_cache.retention.route_stats_days', 365))->toDateString();
        $done['route_stats'] = $this->deleteInChunks(fn () => RouteStat::query()->where('stat_date', '<', $statsBefore));

        return $done;
    }

    private function deleteInChunks(callable $query): int
    {
        $total = 0;
        do {
            $ids = $query()->limit(self::CHUNK)->pluck('id');
            $deleted = $ids->isEmpty() ? 0 : $query()->whereIn('id', $ids)->delete();
            $total += $deleted;
        } while ($ids->count() === self::CHUNK);

        return $total;
    }
}
