<?php

namespace App\Services\Cartable\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** طرف مکاتبه (داخلی یا خارجی)؛ مبدا/مقصد نامه و طرفین بلاک اسپم */
class Organization extends Model
{
    use SoftDeletes;

    protected $table = 'letter_organizations';

    protected $fillable = ['branch', 'operator_id', 'title', 'email', 'phone', 'address', 'website', 'status'];

    protected $casts = [
        'branch' => 'integer',
        'operator_id' => 'integer',
        'status' => 'boolean',
    ];

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'website' => $this->website,
            'status' => $this->status,
            'operator_id' => $this->operator_id,
            'branch' => $this->branch,
            'created_at' => $this->created_at,
        ];
    }
}
