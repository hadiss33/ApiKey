<?php

namespace App\Services\Mcp;

use App\Services\Mcp\Tools\FlightSearchTool;
use App\Services\Mcp\Tools\HotelRoomPricesTool;
use App\Services\Mcp\Tools\HotelSearchTool;
use App\Services\Mcp\Tools\ProfitLossTool;
use App\Services\Mcp\Tools\WeatherTool;

/**
 * تنها محل تعریف متدهای MCP و محدودیت‌هایشان. عمداً هاردکد است (نه config، env یا دیتابیس):
 * هر تغییرِ دسترسی باید از بازبینی کد بگذرد. چیزی که این‌جا نیست، در دسترس دستیار نیست.
 *
 * برای افزودن متد: یک متد private بسازید و در all() ثبتش کنید. معنی کلیدها در docs/mcp/README.md.
 *
 * محدودیت‌هایی که برای همه‌ی متدها در کد دیگر اعمال می‌شوند و این‌جا قابل خاموش‌کردن نیستند:
 *  - شعبه و اپراتور فقط از توکن؛ اپراتور باید عضو همان شعبه باشد (TokenService::activeMember)
 *  - روت باید authWithJwt داشته باشد (RouteExecutor)
 *  - فقط فیلدهای نام‌برده برمی‌گردند (ResponseFilter)
 *  - توکن عمومی (ویجت سایت) فقط متدهای 'public' => true را می‌بیند؛ متد روتی هرگز عمومی نمی‌شود
 */
class McpTools
{
    /** تا false است هیچ متد غیر GET دیده یا اجرا نمی‌شود */
    private const ALLOW_WRITE = false;

    /** روت‌هایی که هرگز متد MCP نمی‌شوند (پیشوند بخش‌به‌بخش) */
    private const DENY = [
        'api/v2/mcp',
        'api/v2/api-keys',
        'api/v2/auth',
        'api/v2/operator',
        'api/v2/ai',
        'api/v2/system-log/access',
        'api/v2/reservation',
    ];

    public function allowWrite(): bool
    {
        return self::ALLOW_WRITE;
    }

    /** @return string[] */
    public function deny(): array
    {
        return self::DENY;
    }

    /** @return array<string, array> */
    public function all(): array
    {
        $tools = [
            'my_references_management' => $this->myReferencesManagement(),
            'my_references_cashier' => $this->myReferencesCashier(),
            'branch_profit_loss' => $this->branchProfitLoss(),
            'search_flights' => $this->searchFlights(),
            'search_hotels' => $this->searchHotels(),
            'hotel_room_prices' => $this->hotelRoomPrices(),
        ];

        if (config('mcp.weather.enabled')) {
            $tools['weather_forecast'] = $this->weatherForecast();
        }

        return $tools;
    }

    /** پرواز؛ برای مهمان و اپراتور */
    private function searchFlights(): array
    {
        return [
            'title' => 'جستجوی پرواز',
            'description' => 'Bookable flights of this agency between two airports on a date, adult price in Rial. Own charters are listed first. Use IATA codes (Tehran THR, Mashhad MHD). Always tell the returned weather and a suggestion.',
            'handler' => FlightSearchTool::class,
            'public' => true,
            'params' => [
                'origin' => ['type' => 'string', 'required' => true, 'max_length' => 3, 'description' => 'Origin IATA code'],
                'destination' => ['type' => 'string', 'required' => true, 'max_length' => 3, 'description' => 'Destination IATA code'],
                'date' => ['type' => 'date', 'required' => true, 'description' => 'Departure date, Gregorian YYYY-MM-DD'],
                'return_date' => ['type' => 'date', 'description' => 'Return date for a round trip, Gregorian YYYY-MM-DD'],
            ],
        ];
    }

    private function searchHotels(): array
    {
        return [
            'title' => 'جستجوی اقامتگاه',
            'description' => 'Hotels of a city. Those with this agency\'s own charter come first. For prices call hotel_room_prices with hotel_id. Always tell the returned weather and a suggestion.',
            'handler' => HotelSearchTool::class,
            'public' => true,
            'params' => [
                'city' => ['type' => 'string', 'required' => true, 'max_length' => 60, 'description' => 'City name, e.g. مشهد or kish'],
                'name' => ['type' => 'string', 'max_length' => 60, 'description' => 'Part of the hotel name'],
                'stars' => ['type' => 'integer', 'min' => 1, 'max' => 5],
            ],
        ];
    }

    private function hotelRoomPrices(): array
    {
        return [
            'title' => 'قیمت اتاق‌های اقامتگاه',
            'description' => 'Room sale prices (Rial, whole stay) of one hotel between checkin and checkout. hotel_id comes from search_hotels.',
            'handler' => HotelRoomPricesTool::class,
            'public' => true,
            'params' => [
                'hotel_id' => ['type' => 'integer', 'required' => true, 'min' => 1],
                'checkin' => ['type' => 'date', 'required' => true, 'description' => 'Gregorian YYYY-MM-DD'],
                'checkout' => ['type' => 'date', 'required' => true, 'description' => 'Gregorian YYYY-MM-DD'],
                'adults' => ['type' => 'integer', 'min' => 1, 'max' => 9],
            ],
        ];
    }

    private function weatherForecast(): array
    {
        return [
            'title' => 'پیش‌بینی آب‌وهوا',
            'description' => 'Daily weather forecast of a city (up to 8 days ahead). Use it to advise on travel dates and destinations.',
            'handler' => WeatherTool::class,
            'public' => true,
            'params' => [
                'city' => ['type' => 'string', 'required' => true, 'max_length' => 60],
                'from' => ['type' => 'date', 'required' => true, 'description' => 'Gregorian YYYY-MM-DD'],
                'to' => ['type' => 'date', 'description' => 'Gregorian YYYY-MM-DD'],
            ],
        ];
    }

    /** لیست رفرنس مدیریت (با مبالغ) */
    private function myReferencesManagement(): array
    {
        return $this->ownReferenceSearch() + [
            'title' => 'لیست رفرنس‌های من (مدیریت)',
            'description' => 'The signed-in operator\'s own references created between two dates, with sale and received amounts (Rial). Buy and profit appear only if allowed. 10 rows per page.',
            'route' => 'api/v2/trade',
            'access' => 'trade.list',
            'own_references' => ['list' => 'items', 'id' => 'SystemSerial'],
            'fields' => [
                'items.*.SerialId', 'items.*.DateTime.Placeholder', 'items.*.Type.Placeholder', 'items.*.RouteTitle',
                'items.*.Status', 'items.*.Leader.title_fa', 'items.*.Leader.TitleFa',
                'items.*.Financial.SumPassenger', 'items.*.Financial.SumSale', 'items.*.Financial.SumReceive',
                'items.*.Financial.BalanceReceived',
            ],
            // «مشاهده سود و زیان» در پنل
            'restricted_fields' => [
                'trade.cost_benefit' => [
                    'items.*.Financial.SumBuy', 'items.*.Financial.SumPayment', 'items.*.Financial.SumWage',
                    'items.*.Financial.SumPenaltyBuy', 'items.*.Financial.SumPenaltySale', 'items.*.Financial.BalancePaid',
                    'items.*.Financial.Profit', 'items.*.Financial.PercentProfit',
                ],
            ],
        ];
    }

    /** لیست رفرنس صندوق (بدون مبلغ) */
    private function myReferencesCashier(): array
    {
        return $this->ownReferenceSearch() + [
            'title' => 'لیست رفرنس‌های من (صندوق)',
            'description' => 'Cashier view of the signed-in operator\'s own references between two dates: serial, route, passengers, status. No amounts. 10 rows per page.',
            'route' => 'api/v2/trade/search',
            'access' => 'accounting.cash',
            'own_references' => ['list' => 'items', 'id' => 'system_serial'],
            'fields' => [
                'items.*.serial', 'items.*.datetime.placeholder', 'items.*.type.placeholder', 'items.*.route_title',
                'items.*.count_passengers', 'items.*.status', 'items.*.leader.title_fa', 'items.*.leader.TitleFa',
            ],
        ];
    }

    /**
     * سود و زیان کل شعبه. تنها استثنای قاعده‌ی «فقط رفرنس‌های خود اپراتور»:
     * فقط مدیر (is_admin) که «مشاهده سود و زیان» هم دارد، و فقط شعبه‌ی توکن.
     */
    private function branchProfitLoss(): array
    {
        return [
            'title' => 'سود و زیان شعبه (مدیر)',
            'description' => 'Manager only: profit and loss of the whole branch between two dates (max 31 days), Rial, grouped by operator, route or income type.',
            'handler' => ProfitLossTool::class,
            'admin_only' => true,
            'access' => 'trade.cost_benefit',
            'params' => [
                'from' => ['type' => 'date', 'required' => true, 'description' => 'Gregorian YYYY-MM-DD'],
                'to' => ['type' => 'date', 'required' => true, 'description' => 'Gregorian YYYY-MM-DD'],
                'group_by' => ['type' => 'string', 'enum' => ['operator', 'route', 'income'], 'description' => 'Default operator'],
            ],
        ];
    }

    /**
     * بخش مشترک جستجوی رفرنس پنل. کنترلر همه‌ی کلیدهای search را می‌خواند، پس همه مقدار دارند.
     * op = خود اپراتور و show_all = false ثابت‌اند و own_references نتیجه را دوباره با دیتابیس می‌سنجد.
     */
    private function ownReferenceSearch(): array
    {
        return [
            'method' => 'GET',
            'params' => [
                'from' => ['as' => 'search.from', 'type' => 'date', 'required' => true, 'description' => 'Created from (Gregorian YYYY-MM-DD)'],
                'to' => ['as' => 'search.to', 'type' => 'date', 'required' => true, 'description' => 'Created until (Gregorian YYYY-MM-DD)'],
                'offset' => ['as' => 'paginate.start', 'type' => 'integer', 'min' => 0, 'multiple_of' => 10, 'description' => 'Rows to skip: 0, 10, 20, ...'],
            ],
            'defaults' => ['paginate.start' => 0],
            'fixed' => [
                'paginate.length' => 10,
                'search.op' => '@operator',
                'search.show_all' => false,
                'search.r' => '', 'search.status' => '', 'search.pledger' => '', 'search.flightno' => '',
                'search.dt_departure' => '', 'search.ticket_no' => '', 'search.accommodation_id' => '',
                'search.accommodation' => '', 'search.origin' => '', 'search.destination' => '', 'search.vehicle' => '',
                'search.document_status' => '', 'search.income' => '', 'search.route' => '', 'search.passenger' => '',
                'search.citizenship' => '',
            ],
        ];
    }
}
