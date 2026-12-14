<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Mapper;

use App\Services\OTA\Flights\Infrastructure\Persistence\ApiMapper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * مسئول تبدیل و Resolve کردن تامین‌کنندگان سپهر به تامین‌کنندگان سیستم.
 *
 * از جدول mapping_colleagues برای نگاشت شناسه‌های سپهر
 * به شناسه تامین‌کنندگان داخلی استفاده می‌کند.
 */
class SepehrSupplierMapper
{
    public function __construct(
        private readonly ApiMapper $apiMapper,
    ) {}

    /**
     * دریافت اطلاعات تامین‌کننده بر اساس شناسه سپهر.
     */
    public function getSupplier(int $sepehrId, bool $isHub = false): array
    {
        $mapping = DB::table('mapping_colleagues')
            ->select('colleague')
            ->where('sepehr', $sepehrId)
            ->where('status', 1)
            ->first();

        // در حالت Hub تامین‌کننده پیش‌فرض سیستم استفاده می‌شود.
        $colleagueId = ($mapping && !$isHub) ? $mapping->colleague : 1;

        $data            = $this->apiMapper->getColleague($colleagueId);
        $data['base_id'] = $sepehrId;

        return $data;
    }

    /**
     * دریافت اطلاعات تامین‌کننده سیستم متناظر با شناسه سپهر.
     */
    public function getSystemSupplier(int $sepehrId): array
    {
        $mapping = DB::table('mapping_colleagues')
            ->select('colleague')
            ->where('sepehr', $sepehrId)
            ->where('status', 1)
            ->first();

        $colleagueId = $mapping?->colleague ?? 0;

        // در صورت نبود نگاشت، اطلاعات حداقلی بازگردانده می‌شود.
        if ($colleagueId === 0) {
            return [
                'id'            => $sepehrId,
                'title_fa'      => $sepehrId,
                'title_en'      => $sepehrId,
                'first_name'    => $sepehrId,
                'last_name'     => $sepehrId,
                'credit_amount' => $sepehrId,
                'status'        => $sepehrId,
                'base_id'       => $sepehrId,
            ];
        }

        $data            = $this->apiMapper->getColleague($colleagueId);
        $data['base_id'] = $sepehrId;

        // در صورت نامعتبر بودن داده کش، کش همکار حذف می‌شود.
        if (!isset($data['id'])) {
            Redis::delete('colleagues:' . $colleagueId);
        }

        return $data;
    }

    /**
     * تعیین تامین‌کننده اصلی برای پروازهای نایرا
     * بر اساس کد IATA ایرلاین.
     */
    public function resolveNiraSupplier(string $airlineIata, int $fallbackSepehrId): array
    {
        $map = [
            'NV' => 125,  // کارون
            'VR' => 129,  // وارش
            'I3' => 134,  // آتا
            'HH' => 123,  // تابان
            'QB' => 131,  // قشم ایر
            'ZV' => 130,  // زاگرس
        ];

        // در صورت نبود نگاشت، شناسه اصلی سپهر استفاده می‌شود.
        $id = $map[$airlineIata] ?? $fallbackSepehrId;

        return ['id' => $id];
    }
}