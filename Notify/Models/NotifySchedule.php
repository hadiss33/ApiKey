<?php

namespace App\Services\Notify\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotifySchedule extends Model
{
    /** email: مستقیم از NotificationManager؛ بقیه از AlertNotificationService */
    public const CHANNELS = ['bale', 'telegram', 'sms', 'email'];

    protected $table = 'notify_schedule';

    protected $fillable = ['notify_type_id', 'operator_id', 'tenant_id', 'period', 'at_time', 'platform', 'is_active', 'last_run_on'];

    protected $casts = ['operator_id' => 'integer', 'tenant_id' => 'integer', 'period' => 'integer', 'is_active' => 'boolean'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(NotifyType::class, 'notify_type_id');
    }
}
