<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

/** جدول موجود مسیرهای فعال سپهر (flight_active_route): colleague، origin/destination = airports.id و ۷ ستون روز هفته. */
class FlightActiveRoute extends Model
{
    public $timestamps = false;

    protected $table = 'flight_active_route';

    protected $guarded = ['id'];
}
