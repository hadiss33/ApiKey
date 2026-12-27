<?php

namespace App\Services\Mcp\Assistant\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssistantReplyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reply' => $this->resource['reply'],
            'tools' => $this->resource['tools'],
        ];
    }
}
