<?php

namespace App\Services\Cartable\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بلاک ارسال از سازمان مبدا به سازمان مقصد؛ فقط وقتی status روشن است اعمال می‌شود */
class SpamBlock extends Model
{
    protected $table = 'letter_spam_blocks';

    protected $fillable = ['origin_id', 'destination_id', 'reason', 'status'];

    protected $casts = [
        'origin_id' => 'integer',
        'destination_id' => 'integer',
        'status' => 'boolean',
    ];

    public static function isActive(int $originId, int $destinationId): bool
    {
        return self::query()->where('origin_id', $originId)->where('destination_id', $destinationId)->where('status', true)->exists();
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'origin_id')->withTrashed();
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'destination_id')->withTrashed();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'origin_id' => $this->origin_id,
            'origin_title' => $this->origin?->title,
            'destination_id' => $this->destination_id,
            'destination_title' => $this->destination?->title,
            'reason' => $this->reason,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
