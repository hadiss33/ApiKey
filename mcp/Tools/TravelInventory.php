<?php

namespace App\Services\Mcp\Tools;

use App\Lib\BaseService;
use Illuminate\Http\Request;

/** تنها نقطه‌ی تماس متدهای MCP با جستجوی پروژه؛ همان توابعی که سایت صدا می‌زند. */
class TravelInventory
{
    /** @return array{Went?: array, Return?: array} */
    public function flights(array $data, int $branch): array
    {
        // مثل سایت: کانال فروش b2c همان شعبه
        $result = BaseService::combineFlight($data, true, 'b2c-' . $branch, 'b2c', 1);

        return is_array($result) ? $result : [];
    }

    public function hotels(Request $request): array
    {
        $result = BaseService::listAccommodation($request);

        if (isset($result['Data']) && $result['Data'] instanceof \Illuminate\Http\Resources\Json\JsonResource) {
            $result['Data'] = $result['Data']->resolve($request);
        }

        return $result;
    }

    public function rooms(Request $request): array
    {
        return json_decode((string) json_encode(BaseService::getRoomTypePrices($request)), true) ?: [];
    }
}
