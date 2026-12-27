<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\McpToolException;
use Illuminate\Support\Carbon;

/** قیمت فروش اتاق‌ها. فقط قیمت نهایی فروش برمی‌گردد، نه net_price (قیمت تأمین‌کننده). */
class HotelRoomPricesTool implements ToolHandler
{
    private const MAX_ROOMS = 10;

    private const MAX_NIGHTS = 30;

    public function __construct(private readonly TravelInventory $inventory, private readonly BranchContext $context) {}

    public function handle(array $args, McpIdentity $who): array
    {
        $checkin = Carbon::createFromFormat('Y-m-d', $args['checkin'])->startOfDay();
        $checkout = Carbon::createFromFormat('Y-m-d', $args['checkout'])->startOfDay();

        if ($checkin->lt(now()->startOfDay()) || $checkout->lte($checkin) || $checkin->diffInDays($checkout) > self::MAX_NIGHTS) {
            throw new McpToolException('checkin must not be in the past and checkout must be 1 to 30 nights later');
        }

        $input = [
            'accommodation_id' => (int) $args['hotel_id'],
            'checkin_date' => $args['checkin'],
            'checkout_date' => $args['checkout'],
            'adults_count' => $args['adults'] ?? null,
        ];

        $result = $this->context->run($who, array_filter($input), fn ($request) => $this->inventory->rooms($request));

        $rooms = [];

        foreach ($result['Data'] ?? [] as $room) {
            foreach ((array) data_get($room, 'board_type_list') as $board) {
                $price = data_get($board, 'financial_total.markup.board_price.final');

                if ($price > 0) {
                    $rooms[] = [
                        'room' => data_get($room, 'fa_title') ?: data_get($room, 'en_title'),
                        'board' => data_get($board, 'title.fa') ?? data_get($board, 'title_fa'),
                        'total_price' => (int) $price,
                    ];
                }
            }
        }

        usort($rooms, fn ($a, $b) => $a['total_price'] <=> $b['total_price']);

        return ['price_unit' => 'rial', 'rooms' => array_slice($rooms, 0, self::MAX_ROOMS)];
    }
}
