<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Mapper;

/**
 * پاسخ V18 سپهر ⇒ همان شکل V12 (CharterFlights / WebserviceFlights) که mapper خروجی (SepehrApi V1) می‌خواند،
 * تا خروجی جستجو برای کلاینت عوض نشود. خالص (بدون دیتابیس/شبکه).
 *
 * تفاوت‌هایی که اینجا برگردانده می‌شوند: FlightClassList (یا FlightClass تک در جستجوی مسیر) ⇒ Classes، Commission ⇒ Commision،
 * Origin رشته‌ای در Bulk ⇒ {Code, Terminal}، Stop1/Stop2 ⇒ Step1/Step2، CancelationPolicyList ⇒ متن فارسی،
 * Source: Owned ⇒ CharterFlights، ThirdParty ⇒ WebserviceFlights.
 */
final class SepehrV18ShapeMapper
{
    /**
     * @param  list<array<string, mixed>>  $flights  FlightList بالک، یا پروازهای ItineraryList جستجوی مسیر
     * @return array{CharterFlights: list<array>, WebserviceFlights: list<array>}
     */
    public static function toV12(array $flights): array
    {
        $grouped = [];
        foreach ($flights as $flight) {
            $origin = self::airport($flight['Origin'] ?? null);
            $destination = self::airport($flight['Destination'] ?? null);
            $number = (string) ($flight['FlightNumber'] ?? '');
            $departure = (string) ($flight['DepartureDateTime'] ?? '');
            if ($number === '' || $departure === '' || $origin['Code'] === '' || $destination['Code'] === '') {
                continue;
            }

            $group = ($flight['Source'] ?? 'Owned') === 'ThirdParty' ? 'WebserviceFlights' : 'CharterFlights';
            // کلید یکتای مستند: شماره + تاریخ (بدون ساعت) + مسیر؛ تکرار بین صفحه‌ها حذف می‌شود
            $key = implode('|', [$group, $number, substr($departure, 0, 10), $origin['Code'], $destination['Code']]);

            if (! isset($grouped[$key])) {
                $item = [
                    'FlightNumber' => $number,
                    'DepartureDateTime' => $departure,
                    'ArrivalDateTime' => (string) ($flight['ArrivalDateTime'] ?? ''),
                    'Duration' => $flight['Duration'] ?? null,
                    'Aircraft' => $flight['Aircraft'] ?? null,
                    'Airline' => $flight['Airline'] ?? null,
                    'Remarks' => $flight['Remarks'] ?? '',
                    'Origin' => $origin,
                    'Destination' => $destination,
                    // V18 این پرچم‌ها را ندارد و فقط پرواز قابل رزرو برمی‌گرداند
                    'IsAirlineScheduleFlight' => false,
                    'IsParvazSystemiAirline' => false,
                    'Classes' => [],
                ];
                foreach (['Stop1' => 'Step1', 'Stop2' => 'Step2'] as $from => $to) {
                    if (! empty($flight[$from])) {
                        $item[$to] = $flight[$from];
                    }
                }
                $grouped[$key] = ['group' => $group, 'item' => $item];
            }

            $classes = $flight['FlightClassList'] ?? (isset($flight['FlightClass']) ? [$flight['FlightClass']] : []);
            foreach ($classes as $class) {
                $converted = self::flightClass($class);
                if ($converted !== null) {
                    $classKey = $converted['BookingCode'] . '|' . $converted['FareName'];
                    $grouped[$key]['item']['Classes'][$classKey] = $converted;
                }
            }
        }

        $out = ['CharterFlights' => [], 'WebserviceFlights' => []];
        foreach ($grouped as $entry) {
            $item = $entry['item'];
            if ($item['Classes'] === []) {
                continue;
            }
            $item['Classes'] = array_values($item['Classes']);
            $item['CancelationPolicy'] = $item['Classes'][0]['CancelationPolicy'];
            $out[$entry['group']][] = $item;
        }

        return $out;
    }

    private static function airport(mixed $value): array
    {
        if (is_array($value)) {
            return ['Code' => (string) ($value['Code'] ?? ''), 'Terminal' => $value['Terminal'] ?? null];
        }

        return ['Code' => (string) $value, 'Terminal' => null];
    }

    private static function flightClass(mixed $class): ?array
    {
        if (! is_array($class) || empty($class['BookingCode']) || empty($class['AdultFare']['TotalFare'])) {
            return null;
        }

        $cabin = (string) ($class['CabinType'] ?? 'Economy');
        $out = [
            'BookingCode' => (string) $class['BookingCode'],
            'FareName' => (string) ($class['FareName'] ?? ''),
            'CabinType' => str_starts_with($cabin, 'Business') ? 'Business' : $cabin,
            'AvailableSeat' => $class['AvailableSeat'] ?? 0,
            'CancelationPolicy' => self::policyText($class['CancelationPolicyList'] ?? []),
            'BookingPolicy' => null,
        ];

        foreach (['Adult', 'Child', 'Infant'] as $who) {
            $fare = $class[$who . 'Fare'] ?? [];
            $total = (float) ($fare['TotalFare'] ?? 0);
            $out[$who . 'Fare'] = [
                'BaseFare' => $fare['BaseFare'] ?? 0,
                'Tax' => $fare['Tax'] ?? 0,
                // mapper کمیسیون را بر TotalFare تقسیم می‌کند؛ نرخ صفر (نوزاد رایگان) نباید کل جستجو را بشکند
                'TotalFare' => $total > 0 ? $fare['TotalFare'] : 1,
                'Commision' => $fare['Commission'] ?? 0,
                'Markup' => $fare['Markup'] ?? 0,
                'Payable' => $fare['Payable'] ?? 0,
            ];
            $baggage = $class[$who . 'FreeBaggage'] ?? [];
            $out[$who . 'FreeBaggage'] = [
                'CheckedBaggageQuantity' => $baggage['CheckedBaggageQuantity'] ?? 0,
                'CheckedBaggageTotalWeight' => $baggage['CheckedBaggageTotalWeight'] ?? 0,
                'HandBaggageQuantity' => $baggage['HandBaggageQuantity'] ?? 0,
                'HandBaggageTotalWeight' => $baggage['HandBaggageTotalWeight'] ?? 0,
            ];
        }

        return $out;
    }

    private static function policyText(array $list): string
    {
        foreach ($list as $policy) {
            if (($policy['Culture'] ?? '') === 'fa-IR') {
                return (string) ($policy['Text'] ?? '');
            }
        }

        return (string) ($list[0]['Text'] ?? '');
    }
}
