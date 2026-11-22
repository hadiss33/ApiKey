<?php

namespace App\Services\Cartable\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** دسته‌ی نامه؛ اجرایی (is_executable) = نامه‌ی تک‌مرحله‌ای فقط‌نمایشی، بدون مرحله‌ی تعریف‌شده */
class Category extends Model
{
    use SoftDeletes;

    protected $table = 'letter_categories';

    protected $fillable = ['branch', 'operator_id', 'title', 'description', 'is_executable'];

    protected $casts = [
        'branch' => 'integer',
        'operator_id' => 'integer',
        'is_executable' => 'boolean',
    ];

    public function steps(): HasMany
    {
        return $this->hasMany(CategoryStep::class)->orderBy('order')->orderBy('id');
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'is_executable' => $this->is_executable,
            'operator_id' => $this->operator_id,
            'branch' => $this->branch,
            'created_at' => $this->created_at,
        ];
    }
}
