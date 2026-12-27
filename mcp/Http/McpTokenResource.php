<?php

namespace App\Services\Mcp\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Services\Mcp\McpToken */
class McpTokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'public' => $this->operator_id === \App\Services\Mcp\TokenService::PUBLIC_OPERATOR,
            'can_write' => $this->can_write,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
