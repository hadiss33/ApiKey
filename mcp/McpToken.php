<?php

namespace App\Services\Mcp;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class McpToken extends Model
{
    protected $table = 'mcp_tokens';

    protected $fillable = ['tenant_id', 'operator_id', 'name', 'token_hash', 'can_write', 'last_used_at', 'expires_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'tenant_id' => 'int',
        'operator_id' => 'int',
        'can_write' => 'boolean',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** نه لغوشده و نه منقضی */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
