<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\McpToolException;

/** اقامتگاه‌های یک شهر؛ آن‌هایی که چارتر خود شعبه دارند اول. قیمت با متد hotel_room_prices. */
class HotelSearchTool implements ToolHandler
{
    private const MAX = 10;

    public function __construct(private readonly TravelInventory $inventory, private readonly BranchContext $context, private readonly DestinationWeather $weather) {}

    public function handle(array $args, McpIdentity $who): array
    {
        $input = [
            'type' => 'city',
            'value' => $args['city'],
            'paginate' => ['length' => 30, 'start' => 0],
            'filters' => array_filter([
                'name' => $args['name'] ?? null,
                'stars' => isset($args['stars']) ? [$args['stars']] : null,
            ]),
        ];

        $result = $this->context->run($who, $input, fn ($request) => $this->inventory->hotels($request));

        if (empty($result['Status'])) {
            throw new McpToolException((string) ($result['Message'] ?? 'no result'));
        }

        $rows = collect($result['Data'] ?? [])->map(fn ($hotel) => [
            'hotel_id' => data_get($hotel, 'id'),
            'name' => data_get($hotel, 'title.fa') ?: data_get($hotel, 'title.en'),
            'stars' => data_get($hotel, 'rate'),
            'address' => data_get($hotel, 'communicational.address'),
            'own_charter' => (bool) data_get($hotel, 'remarks.special'),
        ])->sortByDesc('own_charter')->take(self::MAX)->values()->all();

        // جستجوی اقامتگاه تاریخ ندارد: سه روز پیش رو
        $weather = $this->weather->for($args['city'], now()->toDateString(), now()->addDays(2)->toDateString());

        return array_filter(['city_weather' => $weather]) + ['hotels' => $rows, 'total_in_city' => data_get($result, 'Table.total')];
    }
}
