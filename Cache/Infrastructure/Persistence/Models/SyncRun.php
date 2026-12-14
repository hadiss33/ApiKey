<?php

namespace App\Services\OTA\Cache\Infrastructure\Persistence\Models;

use App\Models\Official\Panel\ApplicationInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** گزارش هر اجرای کشف/به‌روزرسانی (۳ روز نگه‌داری). متن خطا بدون نام کاربری/رمز حساب ذخیره می‌شود. */
class SyncRun extends Model
{
    public const UPDATED_AT = null;

    public const KIND_DISCOVER = 'discover';
    public const KIND_REFRESH = 'refresh';
    public const KIND_LIVE = 'live';

    protected $table = 'ota_cache_sync_runs';

    protected $fillable = [
        'application_interface_id',
        'kind',
        'slot_id',
        'requests',
        'ok',
        'error',
        'duration_ms',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(ApplicationInterface::class, 'application_interface_id');
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(CacheSlot::class, 'slot_id');
    }

    protected $casts = [
        'ok' => 'boolean',
        'created_at' => 'datetime',
    ];
}
