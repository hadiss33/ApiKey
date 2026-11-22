<?php

namespace App\Services\Cartable\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

/** رونوشت نامه؛ seen_at اولین بازدید گیرنده */
class CarbonCopy extends Model
{
    protected $table = 'letter_carbon_copies';

    protected $fillable = ['letter_id', 'title', 'receiver_type', 'receiver_id', 'type', 'seen_at', 'ip', 'browser'];

    protected $casts = [
        'letter_id' => 'integer',
        'receiver_id' => 'integer',
        'seen_at' => 'datetime',
    ];
}
