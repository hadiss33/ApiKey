<?php

namespace App\Services\Cartable\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** مرحله‌ی تعریف‌شده‌ی یک دسته؛ هنگام ساخت نامه به letter_steps کپی می‌شود */
class CategoryStep extends Model
{
    use SoftDeletes;

    protected $table = 'letter_category_steps';

    protected $fillable = ['category_id', 'title_step', 'order', 'receiver_type', 'receiver_id'];

    protected $casts = [
        'category_id' => 'integer',
        'order' => 'integer',
        'receiver_id' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'title_step' => $this->title_step,
            'order' => $this->order,
            'category_id' => $this->category_id,
            'category_title' => $this->category?->title,
            'receiver_type' => $this->receiver_type,
            'receiver_id' => $this->receiver_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
