<?php

namespace App\Services\Notify\Models;

use Illuminate\Database\Eloquent\Model;

class NotifyParam extends Model
{
    public const TYPES = ['integer', 'string', 'boolean'];

    public $timestamps = false;

    protected $table = 'notify_param';

    protected $fillable = ['notify_type_id', 'type', 'key', 'value'];

    public function typed(): int|string|bool
    {
        return match ($this->type) {
            'integer' => (int) $this->value,
            'boolean' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            default => (string) $this->value,
        };
    }
}
