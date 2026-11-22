<?php

namespace App\Services\Cartable\Presentation\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/** دسته، مرحله‌ی دسته، سازمان، بلاک اسپم و امتیاز؛ شکل خروجی را خود مدل (toApi) تعیین می‌کند */
class ItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return method_exists($this->resource, 'toApi') ? $this->resource->toApi() : (array) $this->resource;
    }
}
