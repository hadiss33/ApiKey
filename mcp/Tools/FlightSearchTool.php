<?php

namespace App\Services\Mcp\Tools;

use App\Services\Mcp\McpIdentity;
use App\Services\Mcp\McpToolException;
use Illuminate\Support\Carbon;
use Morilog\Jalali\Jalalian;

/** پروازهای قابل خرید همان شعبه؛ چارتر خود شعبه اول. */
class FlightSearchTool implements ToolHandler
{
    private const MAX = 10;

    public function __construct(private readonly TravelInventory $inventory, private readonly BranchContext $context, private readonly DestinationWeather $weather) {}

    public function handle(array $args, McpIdentity $who): array
    {
        $origin = $this->iata($args['origin']);
        $destination = $this->iata($args['destination']);
        $departure = $this->jalali($args['date']);
        $returning = isset($args['return_date']) ? $this->jalali($args['return_date']) : null;

        if (isset($args['return_date']) && $args['return_date'] < $args['date']) {
            throw new McpToolException('return_date is before date');
        }

        $data = [
            'OriginIataCode' => $origin,
            'DestinationIataCode' => $destination,
            'DepartureDate' => $departure,
            'ReturningDate' => $returning,
            'only_charters' => false,
        ];

        $result = $this->context->run($who, [], fn () => $this->inventory->flights($data, $who->tenantId));

        $answer = ['price_unit' => 'rial'];

        // قبل از فهرست پروازها تا با کوتاه‌شدن نتیجه حذف نشود
        if ($weather = $this->weather->for($destination, $args['date'], $args['return_date'] ?? null)) {
            $answer['destination_weather'] = $weather;
        }

        $answer['outbound'] = $this->rows($result['Went'] ?? [], $who);

        if ($returning) {
            $answer['return'] = $this->rows($result['Return'] ?? [], $who);
        }

        return $answer;
    }

    private function rows(array $flights, McpIdentity $who): array
    {
        $rows = [];

        foreach ($flights as $flight) {
            // کلاس‌ها از قبل مرتب‌اند: اولین کلاسِ باز = ارزان‌ترین قابل خرید
            $class = collect($flight['Classes'] ?? [])->first(
                fn ($c) => (int) ($c['AvailableSeat'] ?? 0) > 0 && ($c['Reservable'] ?? true)
            );
            $price = $class
                ? (data_get($class, 'BaseData.Financial.Adult.Markup.final') ?: data_get($class, 'Financial.Adult.Payable'))
                : null;

            if (! $price) {
                continue;
            }

            $rows[] = [
                'airline' => data_get($flight, 'Airline.title_fa') ?? data_get($flight, 'Airline.title') ?? data_get($flight, 'Airline.iata'),
                'flight_number' => $flight['FlightNumber'] ?? null,
                'departure' => $flight['DepartureDateTime'] ?? null,
                'type' => $flight['FlightType'] ?? null,
                'cabin' => $class['CabinType'] ?? null,
                'seats' => (int) $class['AvailableSeat'],
                'adult_price' => (int) (float) str_replace(',', '', (string) $price),
                'own_charter' => ($flight['DisplayableService'] ?? null) === 'airplus'
                    && (int) ($flight['ServiceBranch'] ?? 0) === $who->tenantId,
            ];
        }

        // مرتب‌سازی پایدار: ترتیب جستجو داخل هر دسته حفظ می‌شود
        usort($rows, fn ($a, $b) => $b['own_charter'] <=> $a['own_charter']);

        return array_slice($rows, 0, self::MAX);
    }

    private function iata(string $value): string
    {
        $value = strtoupper(trim($value));

        if (! preg_match('/^[A-Z]{3}$/', $value)) {
            throw new McpToolException('origin and destination must be 3-letter IATA codes such as THR, MHD, KIH');
        }

        return $value;
    }

    private function jalali(string $date): string
    {
        $carbon = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();

        if ($carbon->lt(now()->startOfDay())) {
            throw new McpToolException('date is in the past');
        }

        return Jalalian::fromCarbon($carbon)->format('Y-m-d');
    }
}
