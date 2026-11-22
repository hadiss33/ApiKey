<?php

namespace App\Services\Cartable\Infrastructure\Models;

use App\Services\Cartable\Domain\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LetterStep extends Model
{
    use SoftDeletes;

    protected $table = 'letter_steps';

    protected $fillable = [
        'letter_id', 'category_step_id', 'step', 'description', 'manual', 'approved_by', 'approved_at', 'status', 'ip', 'browser',
    ];

    protected $casts = [
        'letter_id' => 'integer',
        'category_step_id' => 'integer',
        'step' => 'integer',
        'manual' => 'boolean',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
        'status' => 'integer',
    ];

    public function letter(): BelongsTo
    {
        return $this->belongsTo(Letter::class);
    }

    public function categoryStep(): BelongsTo
    {
        return $this->belongsTo(CategoryStep::class)->withTrashed();
    }

    /** @return array{0: ?string, 1: ?int} گیرنده‌ی مرحله: دستی ← اپراتور approved_by، خودکار ← گیرنده‌ی مرحله‌ی دسته */
    public function receiver(): array
    {
        if ($this->manual) {
            return ['operator', $this->approved_by];
        }

        return [$this->categoryStep?->receiver_type, $this->categoryStep?->receiver_id];
    }

    /** معادل کوئری Workflow::isResponsible */
    public function scopeResponsibleIs(Builder $query, Actor $actor): Builder
    {
        return $query->where(function (Builder $q) use ($actor) {
            $q->where(fn (Builder $m) => $m->where('manual', true)->where('approved_by', $actor->id))
                ->orWhere(fn (Builder $a) => $a->where('manual', false)->whereHas('categoryStep', function (Builder $c) use ($actor) {
                    $c->where(fn (Builder $r) => $r->where('receiver_type', $actor->type)->where('receiver_id', $actor->id))
                        ->orWhere(fn (Builder $r) => $r->where('receiver_type', 'organization')
                            ->whereIn('receiver_id', Organization::query()->select('id')->where('operator_id', $actor->id)));
                }));
        });
    }
}
