<?php

namespace App\Services\Notify\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class NotifyType extends Model
{
    protected $table = 'notify_type';

    protected $fillable = ['type', 'title', 'channels', 'operator_group', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function params(): HasMany
    {
        return $this->hasMany(NotifyParam::class, 'notify_type_id');
    }

    public function defaultSchedule(): HasOne
    {
        return $this->hasOne(NotifySchedule::class, 'notify_type_id')->whereNull('operator_id');
    }

    /** اپراتورهای انتخاب‌شده‌ی مدیر: ردیف زمان‌بندی با operator_id و بدون tenant (خودش ارسال نمی‌شود) */
    public function assignments(): HasMany
    {
        return $this->hasMany(NotifySchedule::class, 'notify_type_id')->whereNotNull('operator_id')->whereNull('tenant_id');
    }

    /** اگر اپراتور انتخاب شده باشد فقط همان‌ها می‌بینند؛ وگرنه گروه اپراتور تعیین می‌کند */
    public function scopeVisibleTo(Builder $query, int $operatorId, ?string $group): Builder
    {
        return $query->where('is_active', true)->where(fn (Builder $q) => $q
            ->whereHas('assignments', fn (Builder $a) => $a->where('operator_id', $operatorId))
            ->orWhere(fn (Builder $open) => $open
                ->whereDoesntHave('assignments')
                ->where(fn (Builder $g) => $g->whereNull('operator_group')->orWhere('operator_group', (string) $group))));
    }

    /** کانال‌هایی که مدیر برای این گزارش گذاشته (اپراتور فقط بین همین‌ها انتخاب می‌کند) */
    public function channelList(): array
    {
        $list = array_values(array_intersect(NotifySchedule::CHANNELS, explode(',', (string) $this->channels)));

        return $list ?: NotifySchedule::CHANNELS;
    }

    /** انتخاب اپراتور (به ترتیب اولویت) محدود به کانال‌های مجاز؛ چیزی نماند همه‌ی مجازها */
    public function orderChannels(array|string|null $chosen): array
    {
        $allowed = $this->channelList();
        $list = array_values(array_unique(array_intersect(is_string($chosen) ? explode(',', $chosen) : (array) $chosen, $allowed)));

        return $list ?: $allowed;
    }

    /** @return array<string, mixed> */
    public function paramValues(): array
    {
        return $this->params->mapWithKeys(fn (NotifyParam $p) => [$p->key => $p->typed()])->all();
    }
}
