<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use App\Models\Airline;
use App\Models\Official\Panel\ApplicationInterface;
use App\Models\Shared\Airport;
use App\Services\OTA\Cache\Infrastructure\Persistence\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** پرواز تجزیه‌شده‌ی کش (برای تقویم، آمار و تشخیص تغییر؛ خروجی جستجو از پاسخ خام ساخته می‌شود). */
class CacheFlight extends Model
{
    public $timestamps = false;

    protected $table = 'ota_cache_flights';

    protected $fillable = [
        'application_interface_id',
        'origin_airport_id',
        'destination_airport_id',
        'departure_date',
        'departure_at',
        'variant',
        'flight_no',
        'airline_id',
        'is_open',
        'first_seen_at',
        'last_seen_at',
        'closed_at',
    ];

    protected $casts = [
        'departure_date' => DateOnly::class,
        'departure_at' => 'datetime',
        'is_open' => 'boolean',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(ApplicationInterface::class, 'application_interface_id');
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Airport::class, 'origin_airport_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Airport::class, 'destination_airport_id');
    }

    public function airline(): BelongsTo
    {
        return $this->belongsTo(Airline::class, 'airline_id');
    }

    public function fares(): HasMany
    {
        return $this->hasMany(CacheFare::class, 'flight_id');
    }
}
