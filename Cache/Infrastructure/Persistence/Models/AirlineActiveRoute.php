<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * جدول موجود مسیرهای فعال نیرا (airline_active_route): airline و origin/destination به‌صورت IATA و ۷ ستون روز هفته.
 * رفت و برگشت یک ردیف‌اند (جستجو هر دو جهت را می‌خواند)؛ پنل (TradeController) هم از همین می‌خواند.
 */
class AirlineActiveRoute extends Model
{
    public $timestamps = false;

    protected $table = 'airline_active_route';

    protected $guarded = ['id'];

    /** ردیف (ایرلاین، جفت مسیر) در هر دو جهت */
    public function scopePair(Builder $query, string $airline, string $origin, string $destination): Builder
    {
        return $query->where('airline', $airline)->where(function (Builder $q) use ($origin, $destination) {
            $q->where(fn (Builder $w) => $w->where('origin', $origin)->where('destination', $destination))
                ->orWhere(fn (Builder $w) => $w->where('origin', $destination)->where('destination', $origin));
        });
    }
}
