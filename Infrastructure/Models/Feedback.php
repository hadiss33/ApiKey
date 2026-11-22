<?php

namespace App\Services\Cartable\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

/** امتیاز نویسنده به رسیدگی نامه (۰ تا ۵)؛ یکی برای هر نامه */
class Feedback extends Model
{
    protected $table = 'letter_feedback';

    protected $fillable = ['letter_id', 'operator_id', 'score', 'ip', 'browser'];

    protected $casts = [
        'letter_id' => 'integer',
        'operator_id' => 'integer',
        'score' => 'integer',
    ];

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'letter_id' => $this->letter_id,
            'operator_id' => $this->operator_id,
            'score' => $this->score,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
