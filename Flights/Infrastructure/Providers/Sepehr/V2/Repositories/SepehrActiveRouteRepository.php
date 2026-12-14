<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Repositories;

use App\Services\OTA\Flights\Domain\Repositories\ActiveRouteRepositoryInterface;
use Illuminate\Support\Facades\DB;

/**
 * مدیریت مسیرهای فعال (Active Routes) سپهر
 *
 * این Repository مسئول خواندن و به‌روزرسانی
 * مسیرهای فعال دریافت‌شده از وب‌سرویس سپهر است.
 */
class SepehrActiveRouteRepository implements ActiveRouteRepositoryInterface
{
    /**
     * بررسی فعال بودن یک مسیر برای تامین‌کننده در روز مشخص
     *
     * از این متد قبل از فراخوانی Search استفاده می‌شود تا
     * از ارسال درخواست‌های غیرضروری به وب‌سرویس جلوگیری شود.
     */
    public function findRoute(
        int $supplierId,
        int $originId,
        int $destinationId,
        string $dayOfWeek
    ): ?object {
        return DB::table('flight_active_route')
            ->select('id')
            ->where('colleague', $supplierId)
            ->where('origin', $originId)
            ->where('destination', $destinationId)
            ->where($dayOfWeek, true)
            ->first();
    }

    /**
     * ثبت یا به‌روزرسانی مسیر فعال
     *
     * در فرآیند SyncActiveRoutes استفاده می‌شود.
     * اگر مسیر قبلاً وجود داشته باشد Update شده
     * و در غیر این صورت رکورد جدید ایجاد می‌شود.
     */
    public function upsert(array $data): void
    {
        $existing = DB::table('flight_active_route')
            ->where('colleague', $data['colleague'])
            ->where('origin', $data['origin'])
            ->where('destination', $data['destination'])
            ->first();

        if (is_null($existing)) {

            // مسیر برای اولین بار از سپهر دریافت شده است
            DB::table('flight_active_route')->insert($data);

        } else {

            // بروزرسانی روزهای فعال مسیر موجود
            DB::table('flight_active_route')
                ->where('id', $existing->id)
                ->update($data);
        }
    }
}