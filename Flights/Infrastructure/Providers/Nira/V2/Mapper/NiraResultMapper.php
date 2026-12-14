<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Mapper;

use App\Http\Controllers\Api\Panel\V2\StaticController;
use App\Models\Shared\Airport;
use App\Services\OTA\Flights\Infrastructure\Providers\Nira\V2\Parsers\FareParser;
use App\Support\Performance\SearchMemo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * پاسخ خام نیرا ← شکل خروجی سیستم. شکل خروجی همان نسخه‌ی قبلی است (جستجو، پنل و سند به آن وابسته‌اند).
 * خالص از نظر شبکه: هیچ درخواستی به نیرا نمی‌زند.
 */
final class NiraResultMapper
{
    public static $isHub = false;

    /**
     * @param array $data پاسخ AvailabilityFareJS
     * @param object $airline ردیف application_interface
     * @param callable(array, string, string): array $fareResolver نرخ هر کلاس (خروجی fare())
     */
    public static function flights(array $data, object $airline, mixed $branch, callable $fareResolver): array
    {
        $serviceId = false;
            foreach ($data['AvailableFlights'] as $flight) {
                $Classes = [];
                foreach ($flight['ClassesStatus'] as $item) {
                    if (is_numeric($item['Price']) && $item['Price'] !== '-') {
                        $lastCharCap = substr($item['Cap'], -1);
                        if ($lastCharCap == 'A') {
                            $classStatus = 'reservable';
                            $availableSeat = 9;
                            $reservable = true;
                        } elseif ($lastCharCap == 'X') {
                            $classStatus = 'canceled';
                            $availableSeat = false;
                            $reservable = false;
                        } elseif ($lastCharCap == 'C' || $lastCharCap === '0') {
                            // طبق مستند NRS «0» یعنی بدون صندلی (پر)؛ قبلاً قابل رزرو نشان داده می‌شد (تصمیم کاربر 2026-12-08)
                            $classStatus = 'full';
                            $availableSeat = false;
                            $reservable = false;
                        } else {
                            $classStatus = 'reservable';
                            $availableSeat = $lastCharCap;
                            $reservable = true;
                        }
                        $fareDepartureDateTime = explode(' ', $flight['DepartureDateTime']);
                        $fareResponse = $fareResolver($flight, $item['FlightClass'], $fareDepartureDateTime[0]);
                        $tempFinancial = $fareResponse['fare'] ?? null;
                        $baggageInf = $fareResponse['baggage'] ?? null;
                        $Classes[] = [
                            'FlightStatus' => true,
                            'Reservable' => $reservable,
                            'Status' => $classStatus,
                            'CancelationPolicy' => false,
                            'BookingPolicy' => false,
                            'Supplier' => self::getDetails('supplier', 1, true, $branch, (array) $airline),
                            'SystemSupplier' =>  self::getDetails('system_supplier', 34, true, $branch, (array) $airline),
                            'FlightId' => false,
                            'FareName' => false,
                            'CabinType' => self::getClassName($item['FlightClass']),
                            'AvailableSeat' => $availableSeat,
                            'Rules' => false,
                            'Financial' => $tempFinancial,
                            'BaseData' => [
                                "Supplier" => [
                                    'Supplier' => self::getDetails('supplier', 1, true, $branch, (array) $airline),
                                    'SystemSupplier' =>  self::getDetails('system_supplier', 34, true, $branch, (array) $airline)
                                ],
                                'Financial' => $tempFinancial
                            ],
                            'Baggage' => $baggageInf,
                            'Remarks' => [
                                'Inbound' => [
                                    'AirlineSupplier' => false,
                                    'TourRequirement' => false,
                                    'OneWayRequirement' => false,
                                    'RoundtripRequirement' => false,
                                    'PhoneRequirement' => false,
                                    'FlightReturn' => false,
                                    'DateReturn' => false,
                                    'Description' => false,
                                    'Special' => false,
                                    'Warranty' => false,
                                ],
                                "Outbound" => false
                            ]
                        ];
                    }
                }

                if (empty($Classes)) {
                    $Classes[] = [
                        'FlightStatus' => false,
                        'Reservable' => false,
                        'Status' => 'full',
                        'CancelationPolicy' => false,
                        'BookingPolicy' => false,
                        'Supplier' => self::getDetails('supplier', 1, true, $branch, (array) $airline),
                        'SystemSupplier' =>  self::getDetails('system_supplier', 34, true, $branch, (array) $airline),
                        'FlightId' => false,
                        'FareName' => false,
                        'CabinType' => self::getClassName('Y'),
                        'AvailableSeat' => false,
                        'Rules' => false,
                        'Financial' => [
                            'PriceAdditions' => [
                                'Citizens' => false,
                            ],
                            'CommissionPaid' => [
                                'Percentage' => false,
                                'Transaction' => false,
                                'MembershipRight' => false,
                            ],
                            'Adult' => [
                                'BaseFare' => false,
                                'Tax' => false,
                                'Markup' => false,
                                'TotalFare' => false,
                                'Payable' => 0,
                                'Commission' => [
                                    'Percentage' => false,
                                    'Final' => false,
                                    'Price' => false
                                ]
                            ],
                            'Child' => [
                                'BaseFare' => false,
                                'Tax' => false,
                                'Markup' => false,
                                'TotalFare' => false,
                                'Payable' => false,
                                'Commission' => [
                                    'Percentage' => false,
                                    'Final' => false,
                                    'Price' => false
                                ]
                            ],
                            'Infant' => [
                                'BaseFare' => false,
                                'Tax' => false,
                                'Markup' => false,
                                'TotalFare' => false,
                                'Payable' => false,
                                'Commission' => [
                                    'Percentage' => false,
                                    'Final' => false,
                                    'Price' => false
                                ]
                            ]
                        ],
                        'BaseData' => [
                            "Supplier" => [
                                'Supplier' => self::getDetails('supplier', 1, true, $branch, (array) $airline),
                                'SystemSupplier' =>  self::getDetails('system_supplier', 34, true, $branch, (array) $airline)
                            ],
                            'Financial' => [
                                'PriceAdditions' => [
                                    'Citizens' => false,
                                ],
                                'CommissionPaid' => [
                                    'Percentage' => false,
                                    'Transaction' => false,
                                    'MembershipRight' => false,
                                ],
                                'Adult' => [
                                    'BaseFare' => false,
                                    'Tax' => false,
                                    'Markup' => false,
                                    'TotalFare' => false,
                                    'Payable' => 0,
                                    'Commission' => [
                                        'Percentage' => false,
                                        'Final' => false,
                                        'Price' => false
                                    ]
                                ],
                                'Child' => [
                                    'BaseFare' => false,
                                    'Tax' => false,
                                    'Markup' => false,
                                    'TotalFare' => false,
                                    'Payable' => false,
                                    'Commission' => [
                                        'Percentage' => false,
                                        'Final' => false,
                                        'Price' => false
                                    ]
                                ],
                                'Infant' => [
                                    'BaseFare' => false,
                                    'Tax' => false,
                                    'Markup' => false,
                                    'TotalFare' => false,
                                    'Payable' => false,
                                    'Commission' => [
                                        'Percentage' => false,
                                        'Final' => false,
                                        'Price' => false
                                    ]
                                ]
                            ]
                        ],
                        'Baggage' => [
                            'Adult' => [
                                'Trunk' => [
                                    'Number' => false,
                                    'TotalWeight' => false
                                ],
                                'Hand' => [
                                    'Number' => false,
                                    'TotalWeight' => false
                                ]
                            ],
                            'Child' => [
                                'Trunk' => [
                                    'Number' => false,
                                    'TotalWeight' => false
                                ],
                                'Hand' => [
                                    'Number' => false,
                                    'TotalWeight' => false
                                ]
                            ],
                            'Infant' => [
                                'Trunk' => [
                                    'Number' => false,
                                    'TotalWeight' => false
                                ],
                                'Hand' => [
                                    'Number' => false,
                                    'TotalWeight' => false
                                ]
                            ]
                        ],
                        'Remarks' => [
                            'Inbound' => [
                                'AirlineSupplier' => false,
                                'TourRequirement' => false,
                                'OneWayRequirement' => false,
                                'RoundtripRequirement' => false,
                                'PhoneRequirement' => false,
                                'FlightReturn' => false,
                                'DateReturn' => false,
                                'Description' => false,
                                'Special' => false,
                                'Warranty' => false,
                            ],
                            "Outbound" => false
                        ]
                    ];
                }

                $origin = SearchMemo::remember('airport.country:' . $flight['Origin'], fn () => Airport::select('country')->where('iata', $flight['Origin'])->first());
                $destination = SearchMemo::remember('airport.country:' . $flight['Destination'], fn () => Airport::select('country')->where('iata', $flight['Destination'])->first());

                $Flights[] = [
                    'Service' => 'nira',
                    'ServiceId' => $serviceId ?: false,
                    'ServiceBranch' => $serviceId ?: false,
                    'DisplayableService' => self::$isHub ? 'airplusHub' : 'nira',
                    'Verified' => true,
                    'FlightType' => 'System',
                    'FlightRoute' => ($origin['country'] != config('app.country_code') || $destination['country'] != config('app.country_code')) ? 'International' : 'Internal',
                    'FlightNumber' => $flight['FlightNo'],
                    'Origin' => [
                        'Iata' => self::getDetails('airport', $flight['Origin'], true),
                        'Terminal' => false
                    ],
                    'Destination' => [
                        'Iata' => self::getDetails('airport', $flight['Destination'], true),
                        'Terminal' => false
                    ],
                    'DepartureDateTime' => $flight['DepartureDateTime'],
                    'ArrivalDateTime' => $flight['ArrivalDateTime'],
                    'Duration' => false,
                    'Aircraft' => self::getDetails('aircraft', $flight['AircraftTypeCode'], true),
                    'Airline' => self::getDetails('airline', self::airlineCode($flight, $airline), true),
                    'Remarks' => [
                        'AirlineSupplier' => false,
                        'TourRequirement' => false,
                        'OneWayRequirement' => false,
                        'RoundtripRequirement' => false,
                        'PhoneRequirement' => false,
                        'FlightReturn' => false,
                        'DateReturn' => false,
                        'Description' => false,
                        'Special' => false,
                        'Warranty' => false,
                    ],
                    'ReturningFlight' => false,
                    'Steps' => false,
                    'Classes' => $Classes
                ];
            }
            if (isset($Flights)) {
                $arr = [
                    'Status' => true,
                    'Time' => time(),
                    'CurrencyCode' => 'IRR',
                    'Information' => $Flights
                ];
            } else {
                $arr = [
                    'Status' => false,
                    'Time' => time(),
                    'Code' => '1503',
                    'Message' => false,
                    'Data' => $data['AvailableFlights']
                ];
            }
            return ["Data" => $arr, 'Result' => $data];
    }

    /** مستند: Airline در AvailabilityFare می‌تواند «*» باشد = ایرلاین همان حساب */
    private static function airlineCode(array $flight, object $airline): string
    {
        $code = (string) ($flight['Airline'] ?? '');
        if ($code !== '' && $code !== '*') {
            return $code;
        }
        $data = json_decode((string) ($airline->data ?? ''), true);

        return strtoupper((string) ($data['iata'] ?? $code));
    }

    /** پاسخ FareJS ← ['fare' => ..., 'baggage' => ...] */
    public static function fare(array $data): array
    {
        $sum = fn (string $key) => array_sum(array_map(fn ($tax) => $tax->amount, FareParser::taxes((string) ($data[$key] ?? ''))));
        $childTaxPrice = $sum('ChildTaxes');
        $infantTaxPrice = $sum('InfantTaxes');
        $adultTaxPrice = $sum('AdultTaxes');

            $fare = [
                'PriceAdditions' => [
                    'Citizens' => false,
                ],
                'CommissionPaid' => [
                    'Percentage' => false,
                    'Transaction' => false,
                    'MembershipRight' => false,
                ],
                'Adult' => [
                    'BaseFare' => (int)$data['AdultFare'],
                    'Tax' => $adultTaxPrice,
                    'Markup' => false,
                    'TotalFare' => (int)$data['AdultTotalPrice'],
                    'Payable' => (int)$data['AdultTotalPrice'],
                    'Commission' => [
                        'Percentage' => false,
                        'Final' => false,
                        'Price' => false
                    ]
                ],
                'Child' => [
                    'BaseFare' => (int)$data['ChildFare'],
                    'Tax' => $childTaxPrice,
                    'Markup' => false,
                    'TotalFare' => (int)$data['ChildTotalPrice'],
                    'Payable' => (int)$data['ChildTotalPrice'],
                    'Commission' => [
                        'Percentage' => false,
                        'Final' => false,
                        'Price' => false
                    ]
                ],
                'Infant' => [
                    'BaseFare' => (int)$data['InfantFare'],
                    'Tax' => $infantTaxPrice,
                    'Markup' => false,
                    'TotalFare' => (int)$data['InfantTotalPrice'],
                    'Payable' => (int)$data['InfantTotalPrice'],
                    'Commission' => [
                        'Percentage' => false,
                        'Final' => false,
                        'Price' => false
                    ]
                ]
            ];

            $baggage = [
                'Adult' => [
                    'Trunk' => [
                        'Number' => $data['BaggageAllowancePieces'],
                        'TotalWeight' => $data['BaggageAllowanceWeight']
                    ],
                    'Hand' => [
                        'Number' => false,
                        'TotalWeight' => false
                    ]
                ],
                'Child' => [
                    'Trunk' => [
                        'Number' => $data['BaggageAllowancePieces'],
                        'TotalWeight' => $data['BaggageAllowanceWeight']
                    ],
                    'Hand' => [
                        'Number' => false,
                        'TotalWeight' => false
                    ]
                ],
                'Infant' => [
                    'Trunk' => [
                        'Number' => $data['BaggageAllowancePieces'],
                        'TotalWeight' => $data['BaggageAllowanceWeight']
                    ],
                    'Hand' => [
                        'Number' => false,
                        'TotalWeight' => false
                    ]
                ]
            ];
            return [
                'fare' => $fare,
                'baggage' => $baggage
            ];
    }

    /** پاسخ NRSETR ← اطلاعات بلیط پنل؛ پاسخ بدون شماره‌ی بلیط همان خام برمی‌گردد */
    public static function ticket(array $data): array
    {
            if (isset($data['TicketNo']) && $data['TicketNo']) {
                $ageCode = trim($data['PAX']);
                switch ($ageCode) {
                    case 'AD':
                        $ageCategory = 'Adult';
                        break;
                    case 'CH':
                        $ageCategory = 'Child';
                        break;
                    case 'IN':
                        $ageCategory = 'Infant';
                        break;
                }
                $taxAmount = 0;
                foreach ($data['TAXES'] as $tax) {
                    $taxAmount += $tax['TaxAmount'];
                }
                if (is_numeric(substr($data['PassengerFullName'], 0, 1))) {
                    if (str_contains($data['PassengerFullName'], ' ')) {
                        $sepratedFullName = explode(' ', $data['PassengerFullName']);
                        $sepratedName = explode('/', $sepratedFullName[1]);
                        $gender = substr($sepratedName[1], -2);
                        if ($gender == 'MR' or $gender == 'MS') {
                            $sepratedName[1] = substr($sepratedName[1], 0, -2);
                        } else {
                            $gender = substr($sepratedName[1], -3);
                            if ($gender == 'MRS') {
                                $sepratedName[1] = substr($sepratedName[1], 0, -3);
                            }
                        }
                    }
                } elseif (str_contains($data['PassengerFullName'], ' ')) {
                    $sepratedFullName = explode(' ', $data['PassengerFullName']);
                    $sepratedName = explode('/', $sepratedFullName[0]);
                    $gender = $sepratedFullName[1];
                } else {
                    $sepratedName = explode('/', $data['PassengerFullName']);
                    $gender = substr($sepratedName[1], -2);
                    if ($gender == 'MR' or $gender == 'MS') {
                        $sepratedName[1] = substr($sepratedName[1], 0, -2);
                    } else {
                        $gender = substr($sepratedName[1], -3);
                        if ($gender == 'MRS') {
                            $sepratedName[1] = substr($sepratedName[1], 0, -3);
                        }
                    }
                }
                $ticketInformation = [
                    'TicketNumber' => $data['TicketNo'],
                    'FirstName' => $sepratedName[1],
                    'LastName' => $sepratedName[0],
                    'Gender' => ($gender == 'MR') ? 'Male' : 'Female',
                    'AgeTitle' => $ageCategory,
                    'Inbound' => [
                        'FlightRoute' => ($data['COUPONS'][0]['JourneyType'] == 'Domestic') ? 'Internal' : 'International',
                        'FlightNumber' => $data['COUPONS'][0]['FlightNo'],
                        'PNR' => $data['COUPONS'][0]['PNR'],
                        'Origin' => [
                            'Iata' => self::getDetails('airport', $data['COUPONS'][0]['Origin'], true),
                            'Terminal' => false
                        ],
                        'Destination' => [
                            'Iata' => self::getDetails('airport', $data['COUPONS'][0]['Destination'], true),
                            'Terminal' => false
                        ],
                        'DepartureDateTime' => $data['COUPONS'][0]['Departure'],
                        'Remarks' => $data['History'][0]['Remark'],
                    ],
                    'Financial' => [
                        'PriceAdditions' => [
                            'Citizens' => false,
                        ],
                        'CommissionPaid' => [
                            'Percentage' => false,
                            'Transaction' => false,
                            'MembershipRight' => false,
                        ],
                        $ageCategory => [
                            'BaseFare' => $data['Fare'],
                            'Tax' => $taxAmount,
                            'Markup' => false,
                            'TotalFare' => $data['TotalPrice'],
                            'Payable' => ((int)$data['TotalPrice'] - (int)$data['Comission']),
                            'Commission' => [
                                'Percentage' => false,
                                'Final' => $data['Comission'],
                                'Price' => $data['Comission']
                            ]
                        ]
                    ],
                ];
                if (isset($data['History'][1]) && isset($data['COUPONS'][1])) {
                    $ticketInformation['Outbound'] = [
                        'FlightRoute' => ($data['COUPONS'][1]['JourneyType'] == 'Domestic') ? 'Internal' : 'International',
                        'FlightNumber' => $data['COUPONS'][1]['FlightNo'],
                        'PNR' => $data['COUPONS'][1]['PNR'],
                        'Origin' => [
                            'Iata' => self::getDetails('airport', $data['COUPONS'][1]['Origin'], true),
                            'Terminal' => false
                        ],
                        'Destination' => [
                            'Iata' => self::getDetails('airport', $data['COUPONS'][1]['Destination'], true),
                            'Terminal' => false
                        ],
                        'DepartureDateTime' => $data['COUPONS'][1]['Departure'],
                        'Remarks' => $data['History'][1]['Remark'],
                    ];
                }
                if ($data['History'][0]['Status'] == 'R') {
                    $status = 'refunded';
                } elseif ($data['History'][0]['Status'] == 'I' || $data['History'][0]['Status'] == 'O') {
                    $status = 'Booked';
                } elseif ($data['History'][0]['Status'] == 'F') {
                    $status = 'done';
                } elseif ($data['History'][0]['Status'] == 'S') {
                    $status = 'suspended';
                } else {
                    $status = 'indeterminate';
                }
                $ticketInformation['Status'] = $status;
                $ticketInformation['StatusCode'] = $data['History'][0]['Status'];
                return $ticketInformation;
            } else {
                return $data;
            }
    }

    /** متن خروجی دستور DMB ← مبالغ استرداد */
    public static function refundData(string $data): array
    {
        preg_match('/REFUND\s+DATE\s*([\d]{2}[A-Z]{3}[\d]{4}\s[\d]{4})/', $data, $refundDate);
        preg_match('/SALES\s+FARE\s+([\d,.]+)/', $data, $salesFare);
        preg_match('/REFUNDED\s+FARE\s+([\d,.]+)/', $data, $refundedFare);
        preg_match('/REFUNDED\s+TAXES\s+([\d,.]+)/', $data, $refundedTaxes);
        preg_match('/PENALTY\s+([\d,.]+)/', $data, $penalty);
        preg_match('/REFUNDED\s+AMOUNT\s+([\d,.]+)/', $data, $refundedAmount);

        $refundData = [
            'RefundDate' => trim($refundDate[1] ?? ''),
            'SalesFare' => (int) str_replace(',', '', $salesFare[1] ?? 0),
            'RefundedFare' => (int) str_replace(',', '', $refundedFare[1] ?? 0),
            'RefundedTaxes' => (int) str_replace(',', '', $refundedTaxes[1] ?? 0),
            'Penalty' => (int) str_replace(',', '', $penalty[1] ?? 0),
            'RefundedAmount' => (int) str_replace(',', '', $refundedAmount[1] ?? 0)
        ];

        return $refundData;
    }

    public static function getClassName($class)
    {
        switch ($class) {
            case 'S':
                $tempClass = 'Economy/Coach';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'Y':
                $tempClass = 'Economy/Coach';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'B':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'H':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'K':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'L':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'M':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'N':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'V':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'Q':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'O':
                $tempClass = 'Economy/Coach Discounted';
                $tempClassTitleFa = 'اکونومی';
                break;
            case 'J':
                $tempClass = 'Business Class Premium';
                $tempClassTitleFa = 'بیزینس کلاس';
                break;
            case 'C':
                $tempClass = 'Business Class';
                $tempClassTitleFa = 'بیزینس کلاس';
                break;
            case 'D':
                $tempClass = 'Business Class Discounted';
                $tempClassTitleFa = 'بیزینس کلاس';
                break;
            case 'I':
                $tempClass = 'Business Class Discounted';
                $tempClassTitleFa = 'بیزینس کلاس';
                break;
            case 'Z':
                $tempClass = 'Business Class Discounted';
                $tempClassTitleFa = 'بیزینس کلاس';
                break;
            case 'CP':
                $tempClass = 'Business Class Discounted';
                $tempClassTitleFa = 'بیزینس کلاس';
                break;
            case 'R':
                $tempClass = 'Supersonic or First Class Suit';
                $tempClassTitleFa = 'فرست کلاس';
                break;
            case 'P':
                $tempClass = 'First Class Premium';
                $tempClassTitleFa = 'فرست کلاس';
                break;
            case 'F':
                $tempClass = 'First Class';
                $tempClassTitleFa = 'فرست کلاس';
                break;
            case 'A':
                $tempClass = 'First Class Discounted';
                $tempClassTitleFa = 'فرست کلاس';
                break;
            case 'X':
                $tempClass = 'Free economy ticket';
                $tempClassTitleFa = 'اکونومی';
                break;
            default:
                $tempClass = $class;
                $tempClassTitleFa = 'اکونومی';
                break;
        }
        return [
            "iata" => $class,
            "title" => [
                "fa" => $tempClassTitleFa,
                "en" => $tempClass
            ]
        ];
    }

    public static function getDetails($action, $data, $details = false, $branch = false, $airline = false)
    {
        if ($branch) {
            $tempBranch = SearchMemo::remember('offices:' . json_encode([['base_online'], $branch]), fn () => DB::table('offices')->select('base_online')->where('id', $branch)->first());
            if (is_null($tempBranch->base_online)) {
                $data = 1;
            }
        }
        if (!$details) {
            return $data;
        } else {
            if ($action == 'airline') {
                $iataAirline = SearchMemo::remember('airline.id:' . $data, fn () => DB::table('airlines')->select('id')->where('iata', $data)->orWhere('icao', $data)->first());
                if ($iataAirline) {
                    $airline = StaticController::dataRedis('airline', $iataAirline->id);
                    return $airline;
                } else return ["iata" => $data];
            } else if ($action == 'aircraft') {
                $aircraft = json_decode(Redis::get('aircraft:' . $data), true);
                if (!$aircraft) {
                    $aircraft = DB::table('aircraft')->where('id', $data)->first();
                    if (!is_null($aircraft)) {
                        $aircraft = [
                            "id" => $aircraft->id,
                            "iata" => $aircraft->iata,
                            "icao" => $aircraft->icao,
                            "logo" => $aircraft->image,
                            "model" => $aircraft->model,
                        ];
                        Redis::set('aircraft:' . $data, json_encode($aircraft));
                    } else $aircraft = ["iata" => $data];
                }
                return $aircraft;
            } else if ($action == 'airport') {
                $airport = json_decode(Redis::get('airports:' . $data), true);
                if (!$airport) {
                    $airport = DB::table('airports')
                        ->select(
                            'airports.id as id',
                            'airports.iata as iata',
                            'airports.title as title',
                            'airports.title_fa as title_fa',
                            'airports.country as country',
                            'airports.state as state',
                            'airports.priority as priority',
                            'airports.status as status',
                            'countries.id as country_id',
                            'countries.fa_name as country_title_fa',
                            'countries.en_name as country_title_en',
                            'states.id as state_id',
                            'states.fa_name as state_title_fa',
                            'states.en_name as state_title_en',
                            'cities.id as city_id',
                            'cities.fa_name as city_title_fa',
                            'cities.en_name as city_title_en',
                        )
                        ->where('airports.iata', $data)
                        ->leftJoin('countries', 'countries.id', 'airports.country')
                        ->leftJoin('states', 'states.id', 'airports.state')
                        ->leftJoin('cities', 'cities.id', 'airports.city')
                        ->first();
                    $airport = [
                        "id" => $airport->id,
                        "iata" => $airport->iata,
                        "title" => $airport->title,
                        "title_fa" => $airport->title_fa,
                        "country" => [
                            "id" => $airport->country_id,
                            "title_fa" => $airport->country_title_fa,
                            "title_en" => $airport->country_title_en,
                        ],
                        "state" => [
                            "id" => $airport->state_id,
                            "title_fa" => $airport->state_title_fa,
                            "title_en" => $airport->state_title_en,
                        ],
                        "city" => [
                            "id" => $airport->city_id,
                            "title_fa" => $airport->city_title_fa,
                            "title_en" => $airport->city_title_en,
                        ],
                        "priority" => $airport->priority,
                        "status" => $airport->status,
                    ];
                    Redis::set('airports:' . $data, json_encode($airport));
                }
                return $airport;
            } else if ($action == 'supplier') {
                if ($branch != 2) {
                    $supplierApi = SearchMemo::remember('mapping.airplus:' . json_encode($data), fn () => DB::table('mapping_colleagues')
                        ->select('colleague')
                        ->where('airplus', $data)
                        ->where('status', 1)
                        ->first());
                    if (is_null($supplierApi)) $supplierApi = (object)["colleague" => 1];
                } else {
                    $supplierApi = (object)["colleague" => $airline ? $airline['object'] : 1];
                }
                $supplier = json_decode(Redis::get('colleagues:' . $supplierApi->colleague), true);
                if (!$supplier) {
                    $supplier = DB::table('colleagues')->select('id', 'office as title_fa', 'office as title_en', 'first_name', 'last_name', 'credit_amount', 'status')->where('id', $supplierApi->colleague)->first();
                    if (is_null($supplier)) {
                        $supplier = [
                            "id" => $data,
                            "title_fa" => $data,
                            "title_en" => $data,
                            "first_name" => $data,
                            "last_name" => $data,
                            "credit_amount" => $data,
                            "status" => $data,
                        ];
                    } else
                        Redis::set('colleagues:' . $supplierApi->colleague, json_encode($supplier));
                }

                return $supplier;
            } else if ($action == 'system_supplier') {
                $supplierApi = SearchMemo::remember('mapping.airplus:' . json_encode($data), fn () => DB::table('mapping_colleagues')
                    ->select('colleague')
                    ->where('airplus', $data)
                    ->where('status', 1)
                    ->first());

                if (is_null($supplierApi)) $supplierApi = (object)["colleague" => 0];
                $supplier = json_decode(Redis::get('colleagues:' . $supplierApi->colleague), true);
                if (!$supplier) {
                    $supplier = DB::table('colleagues')->select('id', 'office as title_fa', 'office as title_en', 'first_name', 'last_name', 'credit_amount', 'status')->where('id', $supplierApi->colleague)->first();
                    if (is_null($supplier)) {
                        $supplier = [
                            "id" => $data,
                            "title_fa" => $data,
                            "title_en" => $data,
                            "first_name" => $data,
                            "last_name" => $data,
                            "credit_amount" => $data,
                            "status" => $data,
                        ];
                    } else {
                        Redis::set('colleagues:' . $supplierApi->colleague, json_encode($supplier));
                    }
                }
                return $supplier;
            }
        }
    }
}
