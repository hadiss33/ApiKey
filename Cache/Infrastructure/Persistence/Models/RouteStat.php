<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use App\Services\OTA\Cache\Infrastructure\Persistence\Casts\DateOnly;
use App\Models\Shared\Airport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** آمار روزانه‌ی (مسیر، تاریخ پرواز، روز ثبت)؛ بعد از حذف پروازهای گذشته می‌ماند (۱ سال). */
class RouteStat extends Model
{
    public $timestamps = false;

    protected $table = 'ota_cache_route_stats';

    protected $fillable = [
        'origin_airport_id',
        'destination_airport_id',
        'departure_date',
        'stat_date',
        'searches',
        'flights',
        'min_price',
        'max_price',
        'avg_price',
        'price_changes',
        'seats_start',
        'seats_end',
        'first_full_at',
    ];

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Airport::class, 'origin_airport_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Airport::class, 'destination_airport_id');
    }

    protected $casts = [
        'departure_date' => DateOnly::class,
        'stat_date' => DateOnly::class,
        'first_full_at' => 'datetime',
    ];
}
