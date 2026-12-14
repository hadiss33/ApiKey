<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use App\Models\Official\Panel\ApplicationInterface;
use App\Models\Shared\Airport;
use App\Services\OTA\Cache\Infrastructure\Persistence\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * یک واحد کار کش: (حساب، مبدأ، مقصد، تاریخ). پاسخ خام در Redis زیر redis_key است؛ اینجا فقط وضعیت زمان‌بندی.
 *
 * @property int $id
 * @property int $application_interface_id
 * @property int $origin_airport_id
 * @property int $destination_airport_id
 * @property \Illuminate\Support\Carbon $departure_date
 * @property string|null $redis_key
 * @property string|null $hash
 * @property \Illuminate\Support\Carbon|null $fetched_at
 * @property \Illuminate\Support\Carbon|null $next_due_at
 * @property int $unchanged_count
 * @property int|null $min_seats
 * @property bool $has_open
 * @property int $flight_count
 */
class CacheSlot extends Model
{
    protected $table = 'ota_cache_slots';

    protected $fillable = [
        'application_interface_id',
        'origin_airport_id',
        'destination_airport_id',
        'departure_date',
        'variant',
        'redis_key',
        'hash',
        'fetched_at',
        'next_due_at',
        'unchanged_count',
        'min_seats',
        'has_open',
        'flight_count',
    ];

    protected $casts = [
        'departure_date' => DateOnly::class,
        'fetched_at' => 'datetime',
        'next_due_at' => 'datetime',
        'has_open' => 'boolean',
        'unchanged_count' => 'integer',
        'min_seats' => 'integer',
        'flight_count' => 'integer',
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

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class, 'slot_id');
    }

    public function date(): string
    {
        return $this->departure_date->toDateString();
    }

    /** کلید یکتای (مبدأ، مقصد، تاریخ) داخل یک حساب */
    public function routeKey(): string
    {
        return $this->origin_airport_id . ':' . $this->destination_airport_id . ':' . $this->date();
    }
}
