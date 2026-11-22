<?php

namespace App\Services\Cartable\Infrastructure\Models;

use App\Models\Media;
use App\Services\Cartable\Domain\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Letter extends Model
{
    use SoftDeletes;

    /** پیوست‌ها در جدول عمومی media با این related_category (جدا از cartable_letters کارتابل قدیمی) */
    public const MEDIA_CATEGORY = 'letters';

    protected $table = 'letters';

    protected $fillable = [
        'branch', 'subject', 'body', 'requester_id', 'category_id', 'origin_id', 'destination_id',
        'destination_url', 'current_step_id', 'status', 'ip', 'browser',
    ];

    protected $casts = [
        'branch' => 'integer',
        'requester_id' => 'integer',
        'category_id' => 'integer',
        'origin_id' => 'integer',
        'destination_id' => 'integer',
        'current_step_id' => 'integer',
        'status' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(LetterStep::class)->orderBy('step')->orderBy('id');
    }

    public function currentStep(): BelongsTo
    {
        return $this->belongsTo(LetterStep::class, 'current_step_id');
    }

    public function ccs(): HasMany
    {
        return $this->hasMany(CarbonCopy::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'origin_id')->withTrashed();
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'destination_id')->withTrashed();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Media::class, 'related_id')
            ->where('related_category', self::MEDIA_CATEGORY)
            ->whereNull('deleted_at');
    }

    /** فقط در whereHas معنا دارد: بلاک فعال برای همین جفت مبدا/مقصد */
    public function spamBlocks(): HasMany
    {
        return $this->hasMany(SpamBlock::class, 'origin_id', 'origin_id')
            ->whereColumn('letter_spam_blocks.destination_id', 'letters.destination_id')
            ->where('status', true);
    }

    /** نامه‌هایی که کاربر در آن‌ها نقش دارد: نویسنده، مسئول مرحله‌ی جاری، تاییدکننده‌ی یک مرحله، یا گیرنده‌ی رونوشت */
    public function scopeVisibleTo(Builder $query, Actor $actor): Builder
    {
        return $query->where(function (Builder $q) use ($actor) {
            $q->where('requester_id', $actor->id)
                ->orWhereHas('steps', fn (Builder $s) => $s->where('approved_by', $actor->id))
                ->orWhereHas('ccs', fn (Builder $c) => $c->where('receiver_type', $actor->type)->where('receiver_id', $actor->id))
                ->orWhereHas('currentStep', fn (Builder $s) => $s->responsibleIs($actor));
        });
    }
}
