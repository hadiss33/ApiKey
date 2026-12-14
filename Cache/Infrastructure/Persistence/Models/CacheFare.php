<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** کلاس تجزیه‌شده‌ی یک پرواز کش. مبالغ به ریال. status: open | full | cancelled */
class CacheFare extends Model
{
    protected $table = 'ota_cache_fares';

    protected $fillable = [
        'flight_id',
        'class_code',
        'cap_raw',
        'seats',
        'status',
        'availability_price',
        'adult_payable',
        'child_payable',
        'infant_payable',
        'fare_checked_at',
    ];

    public function flight(): BelongsTo
    {
        return $this->belongsTo(CacheFlight::class, 'flight_id');
    }

    protected $casts = [
        'seats' => 'integer',
        'availability_price' => 'integer',
        'adult_payable' => 'integer',
        'child_payable' => 'integer',
        'infant_payable' => 'integer',
        'fare_checked_at' => 'datetime',
    ];
}
