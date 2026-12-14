<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Api\Hub\V1\HubController;
use App\Http\Controllers\Api\Panel\V2\Accommodation\AccommodationController;
use App\Http\Controllers\Api\Panel\V2\AccountingController;
use App\Http\Controllers\Api\Panel\V2\CreditDebitController;
use App\Http\Controllers\Api\Panel\V2\StaticController;
use App\Http\Controllers\Api\Panel\V2\Trade\Snapshot\SnapshotController;
use App\Http\Controllers\Api\Reservation\V1\ReservationController;
use App\Http\Controllers\Api\TradeController as ApiTradeController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Cron\CronController;
use App\Jobs\SendNotification;
use App\Jobs\SystemLog;
use App\Jobs\UpdateRedis;
use App\Lib\Auxiliary\Visa;
use App\Lib\Helpers\Functions;
use App\Services\OTA\Flights\Infrastructure\Providers\Ravis\V1\RavisApi;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V1\SepehrApi;
use App\Models\Accounting\Announcement\Announcement;
use App\Models\AccountingAccount;
use App\Models\AccountingGeneral;
use App\Models\AccountingGroup;
use App\Models\AccountingMoeen;
use App\Models\CheckOperation;
use App\Models\Shared\City;
use App\Models\Colleague\Colleague;
use App\Models\Sales\Reference;
use App\Models\Shared\Accommodation\Accommodation;
use App\Models\Pledger;
use App\Models\TrainCompany;
use App\Models\BusCompany;
use App\Models\User;
use App\Models\Official\Operators\Operator;
use App\Services\ExternalServiceClient;
use App\Services\Notification\Application\DTOs\BotMessage;
use App\Services\Notification\Application\Services\BotSubscriptionService;
use App\Services\Notification\Domain\Exceptions\SubscriptionNotFoundException;
use App\Support\Security\OtpFraudGuard;
use App\Services\OTA\Accommodations\Infrastructure\Providers\AirPlus\V1\AirPlusApi;
use App\Services\OTA\Accommodations\Infrastructure\Providers\Sepehr\V1\SepehrApi as V1SepehrApi;
use App\Services\OTA\Accommodations\Infrastructure\Providers\SnappTrip\V1\SnappTripApi;
use App\Services\OTA\Accommodations\Infrastructure\Providers\Tport\V1\TportApi;
use App\Services\OTA\Accommodations\Presentation\API\Controllers\AccommodationController as ControllersAccommodationController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;
use App\Http\Controllers\Api\Panel\V2\Notification\NotificationController;


class TerminalController extends Controller
{
    public static function updateCache($titles = [], $data = [], $lang = 'fa', $expire = false, ?Request $request = null)
    {
        $translate = [
            'fa' => [
                'to' => 'به',
                'from' => 'از',
                'until' => 'تا',
                'bus' => 'اتوبوس',
                'train' => 'قطار',
                'aircraft' => 'هواپیما',
                'nights' => 'شب',
                'ticket' => 'بلیط',
                'hotel' => 'هتل',
                'visa' => 'ویزا',
                'insurance' => 'بیمه نامه',
                'service' => 'خدمات',
                'tour' => 'تور',
            ],
            'en' => [
                'to' => 'To',
                'from' => 'From',
                'until' => 'until',
                'bus' => 'bus',
                'train' => 'train',
                'aircraft' => 'aircraft',
                'nights' => 'nights',
                'ticket' => 'Ticket',
                'hotel' => 'Hotel',
                'visa' => 'Visa',
                'insurance' => 'Insurance',
                'service' => 'Service',
                'tour' => 'Tour',
            ],
        ];
        foreach ($titles as $key => $title) {
            if ($title == 'pledgers') {
                $Pledgers = Pledger::select('type', 'serial_id', 'amount')->where('factor', $data[$key])->get();
                foreach ($Pledgers as $Pledger_item) {
                    if ($Pledger_item['type'] == 'operator' || $Pledger_item['type'] == 'personnel') {
                        $Operator = User::select('first_name', 'last_name')->where('id', $Pledger_item['serial_id'])->first();
                        $Pledger[] = [
                            'Type' => $Pledger_item['type'],
                            'Id' => $Pledger_item['serial_id'],
                            'Title' => $Operator['first_name'] . ' ' . $Operator['last_name'],
                            'Amount' => $Pledger_item['amount'],
                        ];
                    } elseif ($Pledger_item['type'] == 'colleague') {
                        $Colleague = Colleague::select('office', 'first_name', 'last_name')->where('id', $Pledger_item['serial_id'])->first();
                        $Pledger[] = [
                            'Type' => $Pledger_item['type'],
                            'Id' => $Pledger_item['serial_id'],
                            'Title' => $Colleague['office'] . ' ' . $Colleague['first_name'] . ' ' . $Colleague['last_name'],
                            'Amount' => $Pledger_item['amount'],
                        ];
                    }
                }
                Redis::set('reference:' . $data[$key] . ':pledgers', json_encode($Pledger));
            } elseif ($title == 'information') {
                $reference = DB::table('references')->select('id', 'status', 'income', 'route')->where('id', $data[$key])->first();
                if ($reference) {
                    if ($reference->status != 5) {
                        $detailsRef = StaticController::getTitleReference($reference);
                    } else {
                        Redis::del('reference:' . $data[$key] . ':information');
                        Redis::del('reference:' . $data[$key] . ':information:title:' . $lang);
                        Redis::del('reference:' . $data[$key] . ':information:type:data');
                        Redis::del('reference:' . $data[$key] . ':information:type:title');
                    }
                } else {
                    logger()->warning('Reference not found while updating cache', ['id' => $data[$key]]);
                }
            } elseif ($title == 'reference_accounting') {
                $search = explode(',', $data[$key]);
                return ApiTradeController::referenceAccounting($search);
            } elseif ($title == 'reference_accounting_delete') {
                return SnapshotController::deleteReferenceSnappshot($data[$key]);
            } elseif ($title == 'reference_item') {
                $TempRoute = '';
                $referenceItem = DB::table('reference_items')->select('id', 'details', 'byproduct', 'product')->where('id', $data[$key])->first();
                $ItemDetails = json_decode($referenceItem->details);
                if ($referenceItem->product == 'online') {
                    if ($referenceItem->byproduct == 'aircraft') {
                        $Origin = DB::table('airports')->where('iata', $ItemDetails->Book->DepartureSegment->Origin->Iata)->first();
                        $Destination = DB::table('airports')->where('iata', $ItemDetails->Book->DepartureSegment->Destination->Iata)->first();
                        $airline = DB::table('airlines')->select('id')->where('iata', $ItemDetails->Book->DepartureSegment->Airline)->first();
                        if ($airline) {
                            $airline = StaticController::dataRedis('airline', $airline->id);
                        }
                        $tempLangTitle = ($lang == 'fa') ? 'title_fa' : 'title';
                        $TempRoute .= ((isset($ItemDetails->Book->DepartureSegment)) ? $Origin->$tempLangTitle . ' ' . $translate[$lang]['to'] . ' ' . $Destination->$tempLangTitle : '') . ' ' . (CalendarUtils::strftime('Y/m/d H:i', strtotime($ItemDetails->Book->DepartureSegment->FlightDateTime))) . (($ItemDetails->Book->DepartureSegment->FlightNumber) ? ' | ' . $ItemDetails->Book->DepartureSegment->FlightNumber : '') . ((! is_null($airline)) ? ' | ' . $airline[$tempLangTitle] : '');
                    }
                } elseif ($referenceItem->product == 'route') {
                    if ($referenceItem->byproduct == 'aircraft') {
                        $Origin = DB::table('airports')->where('iata', $ItemDetails->origin)->first();
                        $Destination = DB::table('airports')->where('iata', $ItemDetails->destination)->first();
                        $airline = StaticController::dataRedis('airline', $ItemDetails->ticket_company);
                        $tempLangTitle = ($lang == 'fa') ? 'title_fa' : 'title';
                        $TempRoute .= $Origin->$tempLangTitle . ' ' . $translate[$lang]['to'] . ' ' . $Destination->$tempLangTitle . ' | ' . $ItemDetails->datetime_departure . ((is_numeric($ItemDetails->flight_no)) ? ' | ' . $ItemDetails->flight_no : '') . ((is_numeric($ItemDetails->ticket_company)) ? ' | ' . $airline[$tempLangTitle] : '');
                    } elseif ($referenceItem->byproduct == 'bus') {
                        $Origin = City::where('id', $ItemDetails->origin)->first();
                        $Destination = City::where('id', $ItemDetails->destination)->first();
                        if ($ItemDetails->ticket_company != '-') {
                            $company = json_decode(Redis::get('busCompany:' . $ItemDetails->ticket_company), true);
                            if (! $company) {
                                $company = BusCompany::query()->where('id', $ItemDetails->ticket_company)->first();
                                Redis::set('busCompany:' . $ItemDetails->ticket_company, json_encode($company));
                            }
                        }
                        if (isset($company)) {
                            if (isset($company['title'])) {
                                $company['title_fa'] = $company['title'] ?? '';
                            } elseif (isset($company->title)) {
                                $company['title_fa'] = $company->title ?? '';
                            } else {
                                $company['title_fa'] = '';
                            }
                        }

                        $TempRoute .= $translate[$lang]['bus'] . ' ';
                        $TempRoute .= $Origin['fa_name'] . ' ' . $translate[$lang]['to'] . ' ' . $Destination['fa_name'] . ' | ' . $ItemDetails->datetime_departure . (($ItemDetails->ticket_company != '-') ? ' | ' . $company['title_fa'] : '');
                    } elseif ($referenceItem->byproduct == 'train') {
                        $Origin = City::where('id', $ItemDetails->origin)->first();
                        $Destination = City::where('id', $ItemDetails->destination)->first();
                        if ($ItemDetails->ticket_company != '-') {
                            $company = json_decode(Redis::get('trainCompany:' . $ItemDetails->ticket_company), true);
                            if (! $company) {
                                $company = TrainCompany::query()->where('id', $ItemDetails->ticket_company)->first();
                                Redis::set('trainCompany:' . $ItemDetails->ticket_company, json_encode($company));
                            }
                        }
                        if (isset($company)) {
                            if (isset($company['title'])) {
                                $company['title_fa'] = $company['title'] ?? '';
                            } elseif (isset($company->title)) {
                                $company['title_fa'] = $company->title ?? '';
                            } else {
                                $company['title_fa'] = '';
                            }
                        }

                        $TempRoute .= $translate[$lang]['train'] . ' ';
                        $TempRoute .= $Origin['fa_name'] . ' ' . $translate[$lang]['to'] . ' ' . $Destination['fa_name'] . ' | ' . $ItemDetails->datetime_departure . (($ItemDetails->ticket_company != '-') ? ' | ' . $company['title_fa'] : '');
                    }
                } elseif ($referenceItem->product == 'hotel') {
                    $Hotel = Accommodation::select('fa_title', 'en_title')->where('id', $ItemDetails->hotel)->first();
                    $LoginHotel = CalendarUtils::createCarbonFromFormat('Ymd', substr(Functions::checkDatetime($ItemDetails->login, ''), 0, 8));
                    $LogoutHotel = CalendarUtils::createCarbonFromFormat('Ymd', substr(Functions::checkDatetime($ItemDetails->logout, ''), 0, 8));
                    $TempRoute .= $translate[$lang]['hotel'] . ' ';
                    $TempRoute .= (is_null($Hotel)) ? $ItemDetails->hotel : (($lang == 'fa') ? $Hotel['fa_title'] : $Hotel['en_title']) . ' ' . $translate[$lang]['from'] . ' ' . substr(Functions::checkDatetime($ItemDetails->login, '/'), 0, 10) . ' ' . $translate[$lang]['until'] . ' ' . substr(Functions::checkDatetime($ItemDetails->logout, '/'), 0, 10) . (($ItemDetails->room_type != '') ? ' | ' . $ItemDetails->room_type : '') . (($ItemDetails->room_view != '') ? ' | ' . $ItemDetails->room_view : '') . (($ItemDetails->room_rate != '') ? ' | ' . $ItemDetails->room_rate : '') . ((! is_null($ItemDetails->description)) ? ' | ' . $ItemDetails->description : '');
                    $TempRoute .= ' (' . abs((int) $LoginHotel->diffInDays($LogoutHotel)) . ' ' . $translate[$lang]['nights'] . ')';
                } elseif ($referenceItem->product == 'visa' || $referenceItem->product == 'insurance' || $referenceItem->product == 'service') {
                    $TempRoute = json_decode(Redis::get('product:' . $lang . ':' . $referenceItem->product . ':' . $ItemDetails->id), true);
                    if (! $TempRoute) {
                        $tempDb = DB::table('products')->where('id', $ItemDetails->id)->first();
                        $tempLang = 'title_' . $lang;
                        $TempRoute = [
                            'id' => $tempDb->id,
                            'title' => $tempDb->$tempLang,
                            'description' => $tempDb->description,
                        ];
                        Redis::set('product:' . $lang . ':' . $referenceItem->product . ':' . $ItemDetails->id, json_encode($TempRoute));
                    }
                    $TempRoute = $TempRoute['title'] . ((isset($ItemDetails->description)) ? ' | ' . $ItemDetails->description : '');
                } elseif ($referenceItem->product == 'refund') {
                    $TempRoute = ($lang == 'fa') ? 'استردادی' : 'Refund';
                } else {
                    $TempRoute .= $translate[$lang]['ticket'];
                }
                Redis::set('reference_item:' . $referenceItem->id . ':information:title:' . $lang, $TempRoute);
            } elseif ($title == 'reference_items') {
                $referenceItems = DB::table('reference_items')->select('id')->where('factor_id', $data[$key])->get();
                foreach ($referenceItems as $referenceItem) {
                    Redis::del('reference_item:' . $referenceItem->id . ':information:title:' . $lang);
                }
            } elseif ($title == 'financial') {
                $financial = ApiTradeController::referenceAccounting($data[$key]);
                if (! is_null($financial)) {
                    // CronController::createManualDocuments(CalendarUtils::strftime('Y-m-d', strtotime(substr($financial['CreatedAt'], 0, 10))));
                    Redis::set('reference:' . $data[$key] . ':information', json_encode($financial));
                }
            } elseif ($title == 'pays') {
                $idPays = explode(',', $data[$key]);
                foreach ($idPays as $idPay) {
                    $tempPay = DB::table('pays')->where('id', $idPay)->first();
                    if (! is_null($tempPay)) {
                        if (! is_null($tempPay->deadline)) {
                            // CronController::createManualDocuments(CalendarUtils::strftime('Y-m-d', strtotime(substr($tempPay['deadline'], 0, 8))));
                        } else {
                            // CronController::createManualDocuments(CalendarUtils::strftime('Y-m-d', strtotime(substr($tempPay['created_at'], 0, 10))));
                        }
                        Redis::set('accounting:pays:' . $idPay, json_encode(CreditDebitController::convertPayDetailsDbToTable($tempPay)));
                    }
                }
            } elseif ($title == 'pay') {
                $tempPay = DB::table('pays')->where('id', $data[$key])->first();
                if (! is_null($tempPay)) {
                    if (! is_null($tempPay->deadline)) {
                        // CronController::createManualDocuments(CalendarUtils::strftime('Y-m-d', strtotime(substr($tempPay['deadline'], 0, 8))));
                    } else {
                        // CronController::createManualDocuments(CalendarUtils::strftime('Y-m-d', strtotime(substr($tempPay['created_at'], 0, 10))));
                    }

                    return Redis::set('accounting:pays:' . $data[$key], json_encode(CreditDebitController::convertPayDetailsDbToTable($tempPay)));
                }
            } elseif ($title == 'payByData') {
                Redis::set('accounting:pays:' . $data[$key]['id'], json_encode(CreditDebitController::convertPayDetailsDbToTable($data[$key])));
            } elseif ($title == 'incomes') {
                $income = StaticController::getTitles('TRADE_INCOME');
                Redis::set('accounting:title:trade_income', json_encode($income));
            } elseif ($title == 'products') {
                $itemDb = DB::table('products')->where('type', $data[$key])->where('status', 1)->get();
                $items = [];
                foreach ($itemDb as $item) {
                    $tempLang = 'title_fa';
                    $items[] = [
                        'id' => $item->id,
                        'title' => $item->$tempLang,
                        'description' => $item->description,
                    ];
                }
                Redis::set('products:fa:' . $data[$key], json_encode($items));
            } elseif ($title == 'accommodations') {
                try {
                    $items = StaticController::getAccommodation(false, 'list');
                    Redis::set('accommodations', json_encode($items));

                    return $items;
                } catch (\Exception $e) {
                    return $e->getMessage();
                }
            } elseif ($title == 'accommodation') {
                $hotel = StaticController::getAccommodation(['key' => 'accommodations.id', 'value' => $data[$key]]);
                Redis::set('accommodations:' . $data[$key], json_encode($hotel));

                return $hotel;
            } elseif ($title == 'deleteCacheDomain') {
                return Cache::forget("domain_check_{$data[$key]}");
            } elseif ($title == 'hotels_details_all') {
                try {
                    $hotels = DB::table('accommodations')->select('id')->where('status', 1)->get();
                    foreach ($hotels as $hotel) {
                        $tempHotel = StaticController::getAccommodation(['key' => 'accommodations.id', 'value' => $hotel->id], 'list');
                        Redis::set('accommodations:' . $hotel->id, json_encode($tempHotel));
                    }
                } catch (\Exception $e) {
                    return $e->getMessage();
                }
            } elseif ($title == 'hotels_details') {
                try {
                    $tempHotel = StaticController::getAccommodation(['key' => 'accommodations.id', 'value' => $data[$key]], 'list');
                    Redis::set('accommodations:' . $data[$key], json_encode($tempHotel));
                } catch (\Exception $e) {
                    return $e->getMessage();
                }
            } elseif ($title == 'airline') {
                $airline = DB::table('airlines')
                    ->select(
                        'airlines.id as id',
                        'airlines.iata as iata',
                        'airlines.icao as icao',
                        'airlines.fa_title as title_fa',
                        'airlines.en_title as title',
                        'airlines.country as country',
                        'airlines.priority as priority',
                        'airlines.status as status',
                        'airlines.logo as logo',
                        'airlines.logotype as logotype',
                        'countries.id as country_id',
                        'countries.fa_name as country_title_fa',
                        'countries.en_name as country_title_en'
                    )
                    ->where('airlines.id', $data[$key])
                    ->where('status', 1)
                    ->leftJoin('countries', 'countries.id', 'airlines.country')
                    ->first();

                if (! is_null($airline->logotype)) {
                    $media = [
                        'logo' => [
                            'small' => '/media/logo/airline/small/' . $airline->logotype,
                            'large' => '/media/logo/airline/large/' . $airline->logotype,
                        ],
                    ];
                } else {
                    $media = [
                        'logo' => [
                            'small' => '/media/airlines/' . $airline->logo,
                            'large' => '/media/airlines/' . $airline->logo,
                        ],
                    ];
                }
                $return = [
                    'id' => $airline->id,
                    'iata' => $airline->iata,
                    'icao' => $airline->icao,
                    'logo' => $airline->logo,
                    'media' => $media,
                    'title' => $airline->title,
                    'title_fa' => $airline->title_fa,
                    'country' => [
                        'id' => $airline->country_id,
                        'title_fa' => $airline->country_title_fa,
                        'title_en' => $airline->country_title_en,
                    ],
                    'priority' => $airline->priority,
                    'status' => $airline->status,
                ];
                Redis::set('airlines:' . $data[$key], json_encode($return));

                return $return;
            } elseif ($title == 'airlines') {
                $airline = DB::table('airlines')
                    ->select(
                        'airlines.id as id',
                        'airlines.iata as iata',
                        'airlines.icao as icao',
                        'airlines.fa_title as title_fa',
                        'airlines.en_title as title',
                        'airlines.country as country',
                        'airlines.priority as priority',
                        'airlines.status as status',
                        'airlines.logo as logo',
                        'airlines.logotype as logotype',
                        'countries.id as country_id',
                        'countries.fa_name as country_title_fa',
                        'countries.en_name as country_title_en'
                    )
                    ->where('airlines.status', 1)
                    ->leftJoin('countries', 'countries.id', 'airlines.country')
                    ->first();

                if (! is_null($airline->logotype)) {
                    $media = [
                        'logo' => [
                            'small' => '/media/logo/airline/small/' . $airline->logotype,
                            'large' => '/media/logo/airline/large/' . $airline->logotype,
                        ],
                    ];
                } else {
                    $media = [
                        'logo' => [
                            'small' => '/media/airlines/' . $airline->logo,
                            'large' => '/media/airlines/' . $airline->logo,
                        ],
                    ];
                }
                $return = [
                    'id' => $airline->id,
                    'iata' => $airline->iata,
                    'icao' => $airline->icao,
                    'logo' => $airline->logo,
                    'media' => $media,
                    'title' => $airline->title,
                    'title_fa' => $airline->title_fa,
                    'country' => [
                        'id' => $airline->country_id,
                        'title_fa' => $airline->country_title_fa,
                        'title_en' => $airline->country_title_en,
                    ],
                    'priority' => $airline->priority,
                    'status' => $airline->status,
                ];
                Redis::set('airlines:' . $data[$key], json_encode($return));

                return $return;
            } elseif ($title == 'flash_all_keys') {
                $keys = Redis::keys($data[$key] . ':*');
                foreach ($keys as $key) {
                    Redis::del(str_replace(['airplus_database_', 'laravel_database_'], '', $key));
                }

                return $keys;
            } elseif ($title == 'country') {
                $country = DB::table('countries')->where('id', $data[$key])->whereNotNull('fa_nationality')->select('id', 'iso', 'fa_name', 'en_name', 'fa_nationality', 'en_nationality')->first();
                Redis::set('countries:' . $country->id, json_encode($country));

                return $country;
            } elseif ($title == 'countries') {
                $countries = DB::table('countries')->whereNotNull('fa_nationality')->select('id', 'iso', 'fa_name', 'en_name', 'fa_nationality', 'en_nationality')->get();
                $return = [];
                foreach ($countries as $key => $value) {
                    Redis::set('countries:' . $value->id, json_encode($value));
                    $return[] = $value;
                }

                return $return;
            } elseif ($title == 'services') {
                $itemDb = DB::table('products')->where('type', $data[$key])->where('status', 1)->get();
                $items = [];
                foreach ($itemDb as $item) {
                    $tempLang = 'title_' . $lang;
                    $items[] = [
                        'id' => $item->id,
                        'title' => $item->$tempLang,
                        'description' => $item->description,
                    ];
                }
                Redis::set('products:' . $lang . ':' . $data[$key], json_encode($items));
            } elseif ($title == 'moeens') {
                $queryMoeens = AccountingMoeen::select(
                    'accounting_moeens.id as id',
                    'accounting_moeens.detailed_first',
                    'accounting_moeens.detailed_second',
                    'accounting_moeens.detailed_third',
                    'accounting_moeens.detailed_fourth',
                    'accounting_moeens.title as moeen_title_fa',
                    'accounting_moeens.code as moeen_code',
                    'accounting_generals.code as general_code',
                    'accounting_groups.code as group_code'
                )
                    ->leftJoin('accounting_generals', 'accounting_generals.id', 'accounting_moeens.general')
                    ->leftJoin('accounting_groups', 'accounting_groups.id', 'accounting_generals.group')
                    ->get();
                foreach ($queryMoeens as $item) {
                    Redis::set('accounting:moeen:' . $item['id'], json_encode($item));
                }
            } elseif ($title == 'moeen') {
                $queryMoeens = AccountingMoeen::select(
                    'accounting_moeens.detailed_first',
                    'accounting_moeens.detailed_second',
                    'accounting_moeens.detailed_third',
                    'accounting_moeens.detailed_fourth',
                    'accounting_moeens.title as moeen_title_fa',
                    'accounting_moeens.code as moeen_code',
                    'accounting_generals.code as general_code',
                    'accounting_groups.code as group_code'
                )
                    ->leftJoin('accounting_generals', 'accounting_generals.id', 'accounting_moeens.general')
                    ->leftJoin('accounting_groups', 'accounting_groups.id', 'accounting_generals.group')
                    ->where('accounting_moeens.id', $data[$key])->first();

                Redis::set('accounting:moeen:' . $data[$key], json_encode($queryMoeens));
            } elseif ($title == 'airport') {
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
                    ->where('airports.iata', $data[$key])
                    ->leftJoin('countries', 'countries.id', 'airports.country')
                    ->leftJoin('states', 'states.id', 'airports.state')
                    ->leftJoin('cities', 'cities.id', 'airports.city')
                    ->first();
                $airport = [
                    'id' => $airport->id,
                    'iata' => $airport->iata,
                    'title' => $airport->title,
                    'title_fa' => $airport->title_fa,
                    'country' => [
                        'id' => $airport->country_id,
                        'title_fa' => $airport->country_title_fa,
                        'title_en' => $airport->country_title_en,
                    ],
                    'state' => [
                        'id' => $airport->state_id,
                        'title_fa' => $airport->state_title_fa,
                        'title_en' => $airport->state_title_en,
                    ],
                    'city' => [
                        'id' => $airport->city_id,
                        'title_fa' => $airport->city_title_fa,
                        'title_en' => $airport->city_title_en,
                    ],
                    'priority' => $airport->priority,
                    'status' => $airport->status,
                ];
                Redis::set('airports:' . strtoupper($data[$key]), json_encode($airport));
            } elseif ($title == 'colleague') {
                return $colleague = DB::table('colleagues')->select('id', 'category', 'office as title_fa', 'office as title_en', 'first_name', 'last_name', 'credit_amount', 'status')->where('id', $data[$key])->first();
                Redis::set('colleagues:' . $data[$key], json_encode($colleague));
            } elseif ($title == 'colleagues') {
                $colleagues = DB::table('colleagues')->select('id', 'category', 'office as title_fa', 'office as title_en', 'first_name', 'last_name', 'credit_amount', 'status')->where('status', 1)->get();
                foreach ($colleagues as $item) {
                    Redis::set('colleagues:' . $item->id, json_encode($item));
                }
            } elseif ($title == 'credit_sign') {
                return CronController::signCredit();
            } elseif ($title == 'updateSnappTripMappingRoom') {
                return SnappTripApi::updateMappingRooms([$data[$key]], false);
            } elseif ($title == 'confirmBookSnapptrip') {
                return ControllersAccommodationController::confirmBook($data[$key], 2);
            } elseif ($title == 'referenceAccounting') {
                if (strpos($data[$key], ',')) {
                    $data[$key] = explode(',', $data[$key]);
                }
                return ApiTradeController::referenceAccounting($data[$key]);
            } elseif ($title == 'add_log_test') {
                $dispath = SystemLog::dispatch(['type' => 'Login', 'data' => 1, 'goal' => 1]);
                $log = Visa::addSystemLog(
                    'Login',
                    1000,
                    2000,
                    false,
                    Carbon::now(),
                    null,
                    1,
                    'c-service-core',
                    'Symfony'
                );
                return [
                    'dispath' => $dispath,
                    'log' => $log
                ];
            } elseif ($title == 'test') {
                $param = $data[$key];
                $service = app(\App\Services\Notification\Application\Services\BotSubscriptionService::class);
                if ($param == 1) {
                    $create = $service->createLinkRequest(1, 'telegram', '09120048556');
                    $link = $service->buildStartLink(1, 'telegram', $create);

                    return [
                        $create,
                        $link
                    ];
                } else if ($param == 2) {
                    // return [
                    //     '09120048556' => $service->checkSubscriberable(2, 'bale', '09334570069'),
                    //     '09130088689' => $service->checkSubscriberable(2, 'bale', '09334570069')
                    // ];
                    return $service->sendOtp(1, 'telegram', '09120048556', '112233');
                } else if ($param == 3) {
                    $service->sendMessage(1, 'telegram', '09120048556', BotMessage::withLinkButton(
                        'رزرو شما با موفقیت ثبت شد.',
                        'مشاهده بلیط',
                        'https://example.com/ticket/123'
                    ));

                    $service->sendMessage(1, 'telegram', '09120048556', new BotMessage(
                        text: 'تصویر بلیط شما',
                        photo: 'https://airplus.app/wp-content/uploads/2024/05/laptop-bg.png',
                        inlineKeyboard: [[['text' => 'دانلود PDF', 'url' => 'https://example.com/ticket.pdf']]],
                    ));
                    return NotificationController::sendNotification('803336434', 'تست بله', 2, 'bale');
                } else if ($param == 4) {
                    return Visa::addSystemLog('Login', 1000, 2000);
                }
            } elseif ($title == 'commitment') {
                $references = DB::table('references')->select('id', 'details')->whereNotNull('details')->get();
                foreach ($references as $factor) {
                    $temp = DB::table('pledgers')->select('id')->where('factor', $factor->id)->first();
                    DB::table('contract')->insert([
                        'page' => 6,
                        'object_type' => 'pledger',
                        'object' => $temp->id,
                        'data' => $factor->details,
                        'created_at' => Carbon::now()->toDateTimeString(),
                        'updated_at' => Carbon::now()->toDateTimeString(),
                    ]);
                }
            } elseif ($title == 'set_test') {
                UpdateRedis::dispatch(['type' => ['test'], 'data' => [$data[$key]]])->onQueue('fastJob');
            } elseif ($title == 'account_bill') {
                $tempData = explode('-', $data[$key]);
                $systemId = $tempData[1];
                if (strlen((int) $data[$key]) == 2) {
                    $id = (int) $data[$key];
                } elseif (strlen((int) $data[$key]) == 4) {
                    $id = (int) substr($data[$key], 2, 2);
                } elseif (strlen((int) $data[$key]) == 7) {
                    $id = (int) substr($data[$key], 6, 3);
                } elseif (strlen((int) $data[$key]) == 10) {
                    $id = (int) substr($data[$key], 7, 3);
                }
                $type = $tempData[0];

                if ($type == 'bank' && strlen((int) $data[$key]) == 10) {
                    $typeDb = 'account';
                    $AccountingAccount = AccountingAccount::select(
                        '*',
                        'accounting_accounts.id as id',
                        'accounting_accounts.type as type'
                    )
                        ->where('accounting_accounts.id', $id)
                        ->leftJoin('accounting_banks', 'accounting_banks.id', 'accounting_accounts.bank')
                        ->first();
                    $Title = ['title' => $AccountingAccount['title_fa'] . ' - ' . $AccountingAccount['branch_name']];
                } else {
                    $typeDb = $type;
                    $id = (int) substr($data[$key], 7, 3);
                    $Title = Accounting::getAccountingTitles($id);
                }

                $ModelBills = DB::table('pays')->where(function ($q) use ($type, $id, $Title) {
                    if ($type == 'account' && $Title) {
                        $q->whereIn('moeen', $Title['query'])->whereIN('status', [3, 4, 6]);
                    } else {
                        $q->where('account_party_type', 'account')->where('account_party', $id)->whereIN('status', [3, 4, 6]);
                    }
                })->orwhere(function ($q) use ($type, $id) {
                    if ($type == 'bank') {
                        $q->where('functor_type', 'account')->where('functor_account', $id)->whereIN('status', [3, 4, 6]);
                    }
                })->get();

                $ModelBills = json_decode($ModelBills, true);
                foreach ($ModelBills as $bill) {
                    $TempDebit = 0;
                    $TempCredit = 0;

                    if (! is_null($bill['deadline']) && $bill['deadline'] != '') {
                        $billYearMonth = \Morilog\Jalali\CalendarUtils::createCarbonFromFormat('Ymd', substr($bill['deadline'], 0, 4) . substr($bill['deadline'], 4, 2) . substr($bill['deadline'], 6, 2))->format('Ym');
                    } else {
                        $billYearMonth = str_replace('-', '', substr($bill['created_at'], 0, 7));
                    }

                    if (! isset($Total[$billYearMonth])) {
                        $Total[$billYearMonth] = [
                            'debit_financial_past' => 0,
                            'credit_financial_past' => 0,
                            'debit_start_period' => 0,
                            'credit_start_period' => 0,
                            'debit_during_period' => 0,
                            'credit_during_period' => 0,
                            'debit_finish_period' => 0,
                            'credit_finish_period' => 0,
                            'debit_balance' => 0,
                            'credit_balance' => 0,
                        ];
                    }

                    if ($type == 'bank') {
                        if ($bill['object_type'] == $typeDb && $bill['object'] == $id) {
                            if ($bill['type'] == 'payment') {
                                $TempDebit = $bill['currency_amount'];
                            } elseif ($bill['type'] == 'receive') {
                                $TempCredit = $bill['currency_amount'];
                            }
                        } elseif ($bill['account_party_type'] == $typeDb && $bill['account_party'] == $id) {
                            if ($bill['type'] == 'payment') {
                                $TempCredit = $bill['currency_amount'];
                            } elseif ($bill['type'] == 'receive') {
                                $TempDebit = $bill['currency_amount'];
                            }
                        } elseif ($bill['functor_type'] == $typeDb && $bill['functor_account'] == $id) {
                            if ($bill['type'] == 'payment') {
                                $TempDebit = $bill['currency_amount'];
                            } elseif ($bill['type'] == 'receive') {
                                $TempCredit = $bill['currency_amount'];
                            }
                        }
                    } else {
                        if ($bill['type'] == 'payment') {
                            $TempDebit = $bill['currency_amount'];
                        } elseif ($bill['type'] == 'receive') {
                            $TempCredit = $bill['currency_amount'];
                        }
                    }

                    $Total[$billYearMonth]['credit_start_period'] += $TempCredit;
                    $Total[$billYearMonth]['credit_during_period'] += $TempCredit;
                    $Total[$billYearMonth]['credit_finish_period'] += $TempCredit;
                    $Total[$billYearMonth]['debit_start_period'] += $TempDebit;
                    $Total[$billYearMonth]['debit_during_period'] += $TempDebit;
                    $Total[$billYearMonth]['debit_finish_period'] += $TempDebit;

                    // افزودن کارمزد خدمات پرداخت بانکی
                    if ($bill['wage'] > 0 && $bill['type'] == 'payment' && $bill['type_pay'] != 'check' && $bill['type_pay'] != 'coupon' && $bill['type_pay'] != 'contract' && $bill['account_party_type'] == 'account' && $bill['account_party'] == $id) {
                        $Total[$billYearMonth]['credit_start_period'] += $TempCredit;
                        $Total[$billYearMonth]['credit_during_period'] += $TempCredit;
                        $Total[$billYearMonth]['credit_finish_period'] += $TempCredit;
                        $Total[$billYearMonth]['credit_balance'] += $bill['wage'];
                    }
                }

                $CheckOperationsID = CheckOperation::Select('check')->where('account_type', 'account')->where('account', $id)->get();
                if (count($CheckOperationsID) > 0) {
                    foreach ($CheckOperationsID as $checksId) {
                        $CheckOperations = CheckOperation::where('check', $checksId['check'])->where('account', $id)->orderBy('id', 'DESC')->get();
                        if (count($CheckOperations) > 0) {
                            foreach ($CheckOperations as $checks) {
                                if (! is_null($checks['date']) && $checks['date'] != '') {
                                    $billYearMonth = \Morilog\Jalali\CalendarUtils::createCarbonFromFormat('Ymd', substr($checks['date'], 0, 4) . substr($checks['date'], 4, 2) . substr($checks['date'], 6, 2))->format('Ym');
                                } else {
                                    $billYearMonth = str_replace('-', '', substr($checks['created_at'], 0, 7));
                                }

                                if (! isset($Total[$billYearMonth])) {
                                    $Total[$billYearMonth] = [
                                        'debit_financial_past' => 0,
                                        'credit_financial_past' => 0,
                                        'debit_start_period' => 0,
                                        'credit_start_period' => 0,
                                        'debit_during_period' => 0,
                                        'credit_during_period' => 0,
                                        'debit_finish_period' => 0,
                                        'credit_finish_period' => 0,
                                        'debit_balance' => 0,
                                        'credit_balance' => 0,
                                    ];
                                }
                                if ($checks['type'] == 'clearing') {
                                    $Total[$billYearMonth]['debit_start_period'] += $checks->Pay['currency_amount'];
                                    $Total[$billYearMonth]['debit_during_period'] += $checks->Pay['currency_amount'];
                                    $Total[$billYearMonth]['debit_finish_period'] += $checks->Pay['currency_amount'];
                                    $Total[$billYearMonth]['debit_balance'] += $checks->Pay['currency_amount'];
                                } elseif ($checks['type'] != 'clearing') {
                                    $Total[$billYearMonth]['credit_start_period'] += $checks->Pay['currency_amount'];
                                    $Total[$billYearMonth]['credit_during_period'] += $checks->Pay['currency_amount'];
                                    $Total[$billYearMonth]['credit_finish_period'] += $checks->Pay['currency_amount'];
                                    $Total[$billYearMonth]['credit_balance'] += $checks->Pay['currency_amount'];
                                }
                            }
                        }
                    }
                }

                if ($type == 'bank') {
                    $type = 'account';
                }
                $financialPasts = StaticController::getFinancialPasts($type, $id, (Jalalian::now())->getYear(), (Jalalian::now())->getYear(), 2);
                $totalFinancialPasts = [
                    'credit' => 0,
                    'debit' => 0,
                ];

                foreach ($financialPasts['opening'] as $financialPast) {
                    $totalFinancialPasts['credit'] += $financialPast['credit'];
                    $totalFinancialPasts['debit'] += $financialPast['debit'];
                    // $FinancialPast = [
                    //     'SerialID' => $financialPast['serial'],
                    //     'DateTime' => (Jalalian::now())->getYear(),
                    //     'Credit' => $financialPast['credit'],
                    //     'Debit' => $financialPast['debit'],
                    //     'Description' => $financialPast['description']['text'],
                    // ];
                }
                if (is_array($financialPasts)) {
                    $billYearMonth = \Morilog\Jalali\CalendarUtils::createCarbonFromFormat('Ymd', (Jalalian::now())->getYear() . '0101')->format('Ym');
                    if (! isset($Total[$billYearMonth])) {
                        $Total[$billYearMonth] = [
                            'debit_financial_past' => 0,
                            'credit_financial_past' => 0,
                            'debit_start_period' => 0,
                            'credit_start_period' => 0,
                            'debit_during_period' => 0,
                            'credit_during_period' => 0,
                            'debit_finish_period' => 0,
                            'credit_finish_period' => 0,
                            'debit_balance' => 0,
                            'credit_balance' => 0,
                        ];
                    }
                    $Total[$billYearMonth]['debit_financial_past'] = $totalFinancialPasts['debit'];
                    $Total[$billYearMonth]['credit_financial_past'] = $totalFinancialPasts['credit'];

                    $Total[$billYearMonth]['debit_balance'] = $Total[$billYearMonth]['debit_finish_period'] + (! is_null($totalFinancialPasts['debit']) ? $totalFinancialPasts['debit'] : 0);
                    $Total[$billYearMonth]['credit_balance'] = $Total[$billYearMonth]['credit_finish_period'] + (! is_null($totalFinancialPasts['credit']) ? $totalFinancialPasts['credit'] : 0);
                } else {
                    $billYearMonth = \Morilog\Jalali\CalendarUtils::createCarbonFromFormat('Ymd', (Jalalian::now())->getYear() . '0101')->format('Ym');
                    if (! isset($Total[$billYearMonth])) {
                        $Total[$billYearMonth] = [
                            'debit_financial_past' => 0,
                            'credit_financial_past' => 0,
                            'debit_start_period' => 0,
                            'credit_start_period' => 0,
                            'debit_during_period' => 0,
                            'credit_during_period' => 0,
                            'debit_finish_period' => 0,
                            'credit_finish_period' => 0,
                            'debit_balance' => 0,
                            'credit_balance' => 0,
                        ];
                    }
                    $Total[$billYearMonth]['debit_financial_past'] = $Total[$billYearMonth]['debit_finish_period'];
                    $Total[$billYearMonth]['credit_financial_past'] = $Total[$billYearMonth]['credit_finish_period'];
                }

                foreach ($Total as $key => $value) {
                    Redis::set('2:accounting:balance:account:financial:' . $systemId . ':' . $key, json_encode($value));
                    foreach ($value as $key2 => $value2) {
                        if (! isset($Finaly[$key2])) {
                            $Finaly[$key2] = 0;
                        }
                        $Finaly[$key2] += $value2;
                    }
                }

                Redis::set('2:accounting:balance:account:financial:' . $systemId, json_encode($Finaly));

                return $Total;
            } elseif ($title == 'redis_flush_all') {
                return Redis::flushDB();
            } elseif ($title == 'config_clear') {
                // مقدار اختیاری: config | route | view | all (پیش‌فرض: config)
                $what = strtolower(trim((string) $data[$key])) ?: 'config';
                $commands = match ($what) {
                    'config' => ['config:clear'],
                    'route' => ['route:clear'],
                    'view' => ['view:clear'],
                    'all' => ['config:clear', 'route:clear', 'view:clear'],
                    default => null,
                };
                if ($commands === null) {
                    return 'Usage: config | route | view | all';
                }
                $out = [];
                foreach ($commands as $cmd) {
                    \Illuminate\Support\Facades\Artisan::call($cmd);
                    $out[] = trim(\Illuminate\Support\Facades\Artisan::output());
                }

                return implode("\n", $out);
            } elseif ($title == 'ota_cache') {
                return self::runOtaCache((string) $data[$key]);
            } elseif ($title == 'nira_check') {
                return self::runNiraCheck((string) $data[$key]);
            } elseif ($title == 'ravis_agency') {
                $RavisApi = new RavisApi;
                $TravelAgencies = $RavisApi->sendRequestFlight('TravelAgencies');
                $return = [];
                if ($TravelAgencies['Status'] == 'Ok') {
                    foreach ($TravelAgencies['Result'] as $key => $item) {
                        $tempApi = DB::table('mapping_colleagues')->where('ravis', $item['KndSys'])->where('status', 1)->first();
                        if (is_null($tempApi)) {
                            $insertId = DB::table('colleagues')->insertGetId([
                                'branch' => 2,
                                'serial' => StaticController::getSerialId('colleague', 2),
                                'category' => 4,
                                'type' => 1,
                                'type_checkout' => 1,
                                'office' => $item['AgencyName'],
                                'site' => $item['AgencyUrl'],
                                'country' => 1,
                                'state' => 1,
                                'city' => 1,
                            ]);
                            $return[] = $key . '- ' . $item['AgencyName'] . ' - ' . $item['KndSys'] . ' - ' . $insertId . ' - ثبت سیستم شد.]';

                            DB::table('mapping_colleagues')->insert([
                                'colleague' => $insertId,
                                'ravis' => $item['KndSys'],
                            ]);
                        } else {
                            $return[] = $key . '- ' . $item['AgencyName'] . ' - ' . $item['KndSys'] . ' - ' . $tempApi->id . ' - قبلا اضافه شده است.';
                            DB::table('mapping_colleagues')->where('id', $tempApi->id)->update([
                                'ravis' => $item['KndSys'],
                            ]);
                        }
                    }
                } else {
                    $return[] = $TravelAgencies['ErrorCode'] . '-' . $TravelAgencies['ErrorMessage'];
                }

                return $return;
            } elseif ($title == 'announcement_calculation') {
                return CronController::announcementCalculation($data[$key]);
            } elseif ($title == 'test_sms_dispatch') {
                return SendNotification::dispatch(['to' => '09120048556', 'body' => $data[$key], 'branch' => 2])->onQueue('fastJob');
            } elseif ($title == 'test_mail_dispatch') {
                return SendNotification::dispatch(['to' => 'ali.shahkochaki7@gmail.com', 'body' => ['type_goal' => 'reference', 'goal' => $data[$key], 'content' => $data[$key]], 'branch' => 2, 'type' => 'mail'])->onQueue('fastJob');
            } elseif ($title == 'test_telegram') {
                return StaticController::sendNotification($data[$key], 'تست سامانه', 2, 'telegram');
            } elseif ($title == 'test_sms') {
                return NotificationController::sendNotification('09120048556', $data[$key], 2);
            } elseif ($title == 'test_email') {
                return NotificationController::sendNotification('ali.shahkochaki7@gmail.com', ['type_goal' => 'reference', 'goal' => $data[$key], 'content' => $data[$key]], 2, 'mail');
            } elseif ($title == 'redis_flush') {
                return Redis::connection(0)->flushAll();
            } elseif ($title == 'cache_flush') {
                return Cache::flush();
            } elseif ($title == 'cron') {
                if ($data[$key] == 'callcenter') {
                    return CronController::callcenter();
                } elseif ($data[$key] == 'createManualDocuments') {
                    return CronController::createManualDocumentsAutomatic('1404-12-13', '1404-12-29');
                } elseif ($data[$key] == 'notifyBeforeTrip') {
                    return CronController::notifyBeforeTrip();
                } elseif ($data[$key] == 'marketRate') {
                    return CronController::marketRate();
                } elseif ($data[$key] == 'announcementCalculation') {
                    return CronController::announcementCalculation();
                } elseif ($data[$key] == 'colleaguesGeneralBilling') {
                    return CronController::colleaguesGeneralBilling();
                } elseif ($data[$key] == 'colleaguesGeneralBillingDelete') {
                    $colleagues = DB::table('colleagues')->where('status', 1)->get();
                    $return = [];
                    foreach ($colleagues as $colleague) {
                        Redis::del('colleagues:general_billing:all' . $colleague->id);
                        Redis::del('colleagues:general_billing:1402' . $colleague->id);
                        Redis::del('colleagues:general_billing:1403' . $colleague->id);
                    }
                } elseif ($data[$key] == 'signCredit') {
                    return CronController::signCredit();
                } elseif ($data[$key] == 'getActiveRoute') {
                    return SepehrApi::sendRequestFlight('GetActiveRoutes', ['Data' => ['FetchSupplierWebserviceFlights' => false]]);
                } elseif ($data[$key] == 'changeApprovedFlightRateToCorrectData') {
                    return CronController::changeApprovedFlightRateToCorrectData();
                } elseif ($data[$key] == 'checkStorageMedia') {
                    return CronController::checkStorage('sotrageToDb', 'media/accommodations/2025/01/jpg');
                } elseif ($data[$key] == 'sotrageZeroByte') {
                    return CronController::checkStorage('sotrageZeroByte', 'media/accommodations/2025/01/jpg');
                } elseif ($data[$key] == 'checkDbMedia') {
                    return CronController::checkStorage('dbToSotrage');
                } elseif ($data[$key] == 'setTempDetails') {
                    return CronController::setTempDetails();
                } elseif ($data[$key] == 'setAlpha3Code') {
                    return CronController::setAlpha3Code();
                } elseif ($data[$key] == 'hubWageCalculation') {
                    return CronController::hubWageCalculation();
                } elseif ($data[$key] == 'checkHubReservation') {
                    return CronController::checkHubReservation();
                } elseif ($data[$key] == 'updateAccommodationFacilities') {
                    return AccommodationController::updateFacilities();
                } elseif ($data[$key] == 'updateAirplusMappedAccommodation') {
                    return SnappTripApi::updateMappingRooms();
                    return AirPlusApi::updateMapping();
                } elseif ($data[$key] == 'updateSepehrMappedAccommodation') {
                    return V1SepehrApi::updateMapping();
                } elseif ($data[$key] == 'updateSnapptripMappedAccommodation') {
                    $accommodations = \Illuminate\Support\Facades\DB::table('accommodation_mapping')
                        ->whereNotNull('snapptrip')
                        ->pluck('accommodation')
                        ->toArray();

                    foreach (array_chunk($accommodations, 50) as $chunk) {
                        \App\Jobs\Accommodation\UpdateSnapptripAccommodationMappingJob::dispatch($chunk);
                    }
                    return ['Status' => true, 'Message' => 'Update Snapptrip Mapped Accommodation jobs dispatched successfully.'];
                } elseif ($data[$key] == 'updateAccommodationMinPrice') {
                    $allKeys = \Illuminate\Support\Facades\Redis::keys('accommodations:min_price:*');
                    foreach (array_chunk($allKeys, 50) as $chunk) {
                        \App\Jobs\Accommodation\UpdateAccommodationMinPriceJob::dispatch($chunk);
                    }
                    return ['Status' => true, 'Message' => 'Update Accommodation Min Price jobs dispatched successfully.'];
                } elseif ($data[$key] == 'updateSnapptripMappedAccommodationRooms') {
                    $accommodations = \Illuminate\Support\Facades\DB::table('accommodation_mapping')
                        ->whereNotNull('snapptrip')
                        ->pluck('accommodation')
                        ->toArray();
                    foreach (array_chunk($accommodations, 50) as $chunk) {
                        \App\Jobs\Accommodation\UpdateSnapptripMappedAccommodationRoomsJob::dispatch($chunk);
                    }
                    return ['Status' => true, 'Message' => 'Update Snapptrip Mapped Accommodation Rooms jobs dispatched successfully.'];
                } elseif ($data[$key] == 'updateTportMappedAccommodationRooms') {
                    return TportApi::updateMappingRooms();
                } elseif ($data[$key] == 'deleteDuplicateSnapptripRooms') {
                    return SnappTripApi::deleteDuplicatRooms();
                } elseif ($data[$key] == 'updateSnapptripMappedAccommodationPolicies') {
                    return SnappTripApi::updateMappingPolicies();
                } elseif ($data[$key] == 'updateAirlineActiveRoute') {
                    return CronController::updateAirlineActiveRoute();
                }
            } elseif ($title == 'update_date_pay_contract') {
                $result = DB::table('pays')->select('id', 'object_type', 'object')->whereIn('type_pay', ['contract', 'coupon'])->whereNull('deadline')->whereNotIn('status', [2, 5])->get();
                $update = [];
                foreach ($result as $item) {
                    if ($item->object_type == 'reference') {
                        $date = DB::table('references')->select('created_at')->where('id', $item->object)->first();
                        if ($date) {
                            DB::table('pays')->where('id', $item->id)->update(['deadline' => Jalalian::forge($date->created_at)->format('%Y%m%d')]);
                            $update[] = $item->id . ' | ' . Jalalian::forge($date->created_at)->format('%Y%m%d');
                        } else {
                            $update[] = $item->id . ' | ' . 'not found';
                        }
                    }
                }

                return $update;
            } elseif ($title == 'update_income_by_id') {
                $result = explode(',', $data[$key]);
                $update = [];
                foreach ($result as $item) {
                    DB::table('references')->where('id', $item)->update(['income' => 23]);
                    TerminalController::updateCache(['financial', 'information'], [$item, $item]);
                    $update[] = $item . ' | to income 23';
                }

                return $update;
            } elseif ($title == 'get_server_time') {
                return [
                    'time' => Carbon::now()->toDateTimeString(),
                    'zone' => Carbon::now()->tzName,
                    'tehran' => Carbon::now('Asia/Tehran'),
                    'create' => Carbon::create(Carbon::now(), 'Asia/Tehran'),
                    'utc0330' => date('Y/m/d h:i:s'),
                ];
            } elseif ($title == 'update_cache_front') {
                return Redis::set('core:cache:update', Carbon::now()->toDayDateTimeString());
            } elseif ($title == 'update_cache_b2c') {
                return Redis::set('core:cache:b2c:update', Carbon::now()->toDayDateTimeString());
            } elseif ($title == 'generate_keys') {
                return StaticController::generateKeys(2);
            } elseif ($title == 'upload_directory_s3') {
                $localDirectory = storage_path('media/hotels'); // مسیر دایرکتوری محلی
                $s3Directory = 'media/hotels'; // مسیر در S3 (می‌توانید آن را تغییر دهید)
                TerminalController::uploadDirectoryToS3($localDirectory, $s3Directory);
            } elseif ($title == 'download_zipped_uploads') {
                return TerminalController::downloadZippedUploads($data[$key]);
            } elseif ($title == 'deleteCacheByKey') {
                $delKey = str_replace('-', ':', $data[$key]);
                // بررسی اینکه آیا کلید شامل * هست
                if (str_ends_with($delKey, '+')) {
                    $delKey = str_replace('+', '*', $delKey);
                    // گرفتن کلیدهای مطابق الگو
                    $keys = Redis::keys($delKey);

                    // اگر کلیدی یافت شد، حذف کن
                    if (! empty($keys)) {
                        foreach ($keys as $key) {
                            Redis::del(str_replace(['airplus_database_', 'laravel_database_'], '', $key));
                        }

                        return 'Items Deleted! ' . $delKey; // چیزی برای حذف نبود
                    }

                    return 'Not Found Items By ' . $delKey; // چیزی برای حذف نبود
                }

                // حذف یک کلید تکی
                return Redis::del($delKey);
            } elseif ($title == 'showCacheByKey') {
                $itemKey = str_replace('-', ':', $data[$key]);
                $return = [];
                // بررسی اینکه آیا کلید شامل * هست
                if (str_ends_with($itemKey, '+')) {
                    $itemKey = str_replace('+', '*', $itemKey);
                    // گرفتن کلیدهای مطابق الگو
                    $keys = Redis::keys($itemKey);

                    // اگر کلیدی یافت شد، حذف کن
                    if (! empty($keys)) {
                        foreach ($keys as $i => $key) {
                            if ($i == 100) {
                                break;
                            }
                            $key = str_replace(['airplus_database_', 'laravel_database_'], '', $key);
                            try {
                                $value = Redis::get($key);
                                if ($value) {
                                    // تلاش برای decode کردن JSON
                                    $decoded = json_decode($value, true);
                                    if (json_last_error() === JSON_ERROR_NONE) {
                                        $return[$key] = $decoded;
                                    } else {
                                        // اگر JSON نبود، مقدار خام را نمایش بده
                                        $return[$key] = $value;
                                    }
                                } else {
                                    $return[$key] = null;
                                }
                            } catch (\Exception $e) {
                                $return[$key] = 'Error: ' . $e->getMessage();
                            }
                        }

                        return $return;
                    }

                    return 'Not Found Items By ' . $itemKey;
                }

                return $itemKey;
            } elseif ($title == 'getFinancialPasts') {
                $explodeKey = explode('.', $data[$key]);

                return StaticController::getFinancialPasts($explodeKey[0], $explodeKey[1], $explodeKey[2], $explodeKey[3], $explodeKey[4]);
            } elseif ($title == 'updateOperatorInTickets') {
                $tickets = DB::table('support_tickets')->select('id', 'department', 'requester')->whereNull('operator')->get();
                $resultDepartments = DB::table('support_departments')->select('id', 'members')->get();
                $departments = [];
                foreach ($resultDepartments as $department) {
                    $departments[$department->id] = json_decode($department->members);
                }
                foreach ($tickets as $ticket) {
                    $note = DB::table('support_notes')->select('operator')->where('ticket', $ticket->id)->whereIn('operator', $departments[$ticket->department])->first();
                    if ($note) {
                        $leader = $note->operator;
                    } else {
                        $leader = $departments[$ticket->department][0];
                    }
                    DB::table('support_tickets')->where('id', $ticket->id)->update(['operator' => $leader]);
                }
            } elseif ($title == 'completeOnlinePurchaseProcess') {
                return CronController::completeOnlinePurchaseProcess($data[$key]);
            }
        }
    }

    /**
     * A function for update cache
     *
     * @param  datatype  $type
     * @param  datatype  $data
     * @return array
     */
    public function urlUpdateCache($type, $data = false)
    {
        $result = TerminalController::updateCache([$type], [$data]);

        return [
            'status' => true,
            'time' => time(),
            'result' => $result,
            'type' => $type,
            'data' => $data,
        ];
    }

    public static function getDataFromCore($type, $data = false)
    {
        if ($type == 'financial_pasts') {
            function getDetailsFinancialPasts($type, $id)
            {
                $title = '';
                if ($type == 'colleague') {
                    $title = DB::table('colleagues')->select('office')->where('id', $id)->first();
                    $title = $title->office;
                } elseif ($type == 'bank') {
                    $accounts = AccountingAccount::select(
                        '*',
                        'accounting_accounts.id as id',
                        'accounting_accounts.type as type'
                    )
                        ->where('accounting_accounts.id', $id)
                        ->leftJoin('accounting_banks', 'accounting_banks.id', 'accounting_accounts.bank')
                        ->first();
                    $title = $accounts['title_fa'] . ' - ' . $accounts['branch_name'] . (($accounts['number'] != '') ? '(' . $accounts['number'] . ')' : '');
                }

                return [
                    'title' => $title,
                    'code' => (($type == 'bank') ? '200' . ($id + 1000) : '800' . ($id + 8200)),
                ];
            }
            $items = [];
            echo "<table border='1'><tbody>";
            foreach ($items as $item) {
                $itemDetails = getDetailsFinancialPasts($item->subject_type, $item->subject);
                echo '<tr>';
                echo '<td>' . $item->id . '</td>';
                echo '<td>' . $item->year . '</td>';
                echo '<td>' . $itemDetails['code'] . '</td>';
                echo '<td>' . $itemDetails['title'] . '</td>';
                echo '<td>' . $item->amount . '</td>';
                echo '<td>' . ($item->amount_type == 'debit' ? 'بستانکار' : 'بدهکار') . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } elseif ($type == 'preferences_old') {
            $lang = 'fa';
            // $items = AccountingPreference::with('Moeen.General.Group')->find(1);
            $class = ['success', 'warning', 'danger', 'primary'];
            $group_nature = ['balance_sheet' => 'ترازنامه ای', 'profit_and_loss' => 'سود و زیانی', 'law_enforcement' => 'انتظامی'];
            $public_nature = ['debtor' => 'بدهکار', 'creditor' => 'بستانکار', 'neutral' => 'خنثی'];

            $ArrGroups = [];
            $ArrGenerals = [];
            $ArrMoeens = [];
            $ArrPreference = [];
            $Groups = AccountingGroup::where('status', 1)->get();
            $Generals = AccountingGeneral::select(
                'accounting_generals.id as id',
                'accounting_generals.title_fa as title_fa',
                'accounting_generals.title_en as title_en',
                'accounting_generals.code as code',
                'accounting_generals.group as group',
                'accounting_generals.nature as nature',
                'accounting_groups.code as group_code',
            )
                ->where('accounting_generals.status', 1)
                ->leftJoin('accounting_groups', 'accounting_groups.id', 'accounting_generals.group')
                ->get();
            $Moeens = AccountingMoeen::select(
                'accounting_moeens.id as id',
                'accounting_moeens.title as title',
                'accounting_moeens.title_en as title_en',
                'accounting_moeens.currency as currency',
                'accounting_moeens.detailed_first as detailed_first',
                'accounting_moeens.detailed_second as detailed_second',
                'accounting_moeens.detailed_third as detailed_third',
                'accounting_moeens.detailed_fourth as detailed_fourth',
                'accounting_moeens.code as  code',
                'accounting_moeens.general as  general',
                'accounting_generals.code as general_code',
                'accounting_groups.code as group_code',
            )
                ->where('accounting_moeens.status', 1)
                ->leftJoin('accounting_generals', 'accounting_generals.id', 'accounting_moeens.general')
                ->leftJoin('accounting_groups', 'accounting_groups.id', 'accounting_generals.group')
                ->get();

            foreach ($Moeens as $moeen) {
                $tempPublicCode = Functions::numberToStringWithPadding($moeen['group_code'], 2) . Functions::numberToStringWithPadding($moeen['general_code'], 2) . Functions::numberToStringWithPadding($moeen['code'], 2);
                if (! is_null($moeen['detailed_first'])) {
                    $connections = StaticController::connectionsAccountPreference($moeen, 'detailed_first', false, 1, -1, false, (int) $data);
                    foreach ($connections as $forMoeen) {
                        foreach ($forMoeen as $items) {
                            foreach ($items as $item) {
                                $ArrPreference[$moeen['id']][$item['id']] = [
                                    'id' => $item['id'],
                                    'serial' => $item['serial'],
                                    'table' => $item['table'],
                                    'public_code' => $item['code'], // $tempPublicCode . Functions::numberToStringWithPadding($item['id'], 2),
                                    'code' => Functions::numberToStringWithPadding($item['id'], 2),
                                    'title' => $item['title'],
                                ];
                            }
                        }
                    }
                }
                $ArrMoeens[$moeen['general']][$moeen['id']] = [
                    'id' => $moeen['id'],
                    'type' => 'moeen',
                    'public_code' => $tempPublicCode,
                    'code' => Functions::numberToStringWithPadding($moeen['code'], 2),
                    'title' => $moeen['title'],
                    'nature' => $moeen['nature'],
                    'nature_check' => $moeen['nature_check'],
                    'currency' => $moeen['currency'],
                    'detailed_first' => (! is_null($moeen['detailed_first'])) ? json_decode($moeen['detailed_first']) : false,
                    'detailed_second' => (! is_null($moeen['detailed_second'])) ? json_decode($moeen['detailed_second']) : false,
                    'detailed_third' => (! is_null($moeen['detailed_third'])) ? json_decode($moeen['detailed_third']) : false,
                    'detailed_fourth' => (! is_null($moeen['detailed_fourth'])) ? json_decode($moeen['detailed_fourth']) : false,
                    'subset' => false,
                ];
                $tempFinancial = null;

                if (array_key_exists($moeen['id'], $ArrPreference)) {
                    $ArrMoeens[$moeen['general']][$moeen['id']]['subset'] = (isset($ArrPreference[$moeen['id']])) ? $ArrPreference[$moeen['id']] : false;
                }
            }

            foreach ($Generals as $general) {
                $tempPublicCode = Functions::numberToStringWithPadding($general['group_code'], 2) . Functions::numberToStringWithPadding($general['code'], 2);
                $tempFinancial = Redis::get(2 . ':accounting:account:balance:' . $tempPublicCode);
                $ArrGenerals[$general['group']][$general['id']] = [
                    'id' => $general['id'],
                    'type' => 'general',
                    'public_code' => $tempPublicCode,
                    'code' => Functions::numberToStringWithPadding($general['code'], 2),
                    'title' => $general['title_' . $lang],
                    'nature' => $general['nature'],
                    'subset' => false,
                    'financial' => (! is_null($tempFinancial) ? json_decode($tempFinancial, true) : false),
                ];
                $tempFinancial = null;

                if (array_key_exists($general['id'], $ArrMoeens)) {
                    $ArrGenerals[$general['group']][$general['id']]['subset'] = (isset($ArrMoeens[$general['id']])) ? $ArrMoeens[$general['id']] : false;
                }
            }

            foreach ($Groups as $group) {
                $tempPublicCode = Functions::numberToStringWithPadding($group['code'], 2);
                $tempFinancial = Redis::get(2 . ':accounting:account:balance:' . $tempPublicCode);
                $ArrGroups[$group['id']] = [
                    'id' => $group['id'],
                    'type' => 'group',
                    'public_code' => $tempPublicCode,
                    'code' => Functions::numberToStringWithPadding($group['code'], 2),
                    'title' => $group['title_' . $lang],
                    'nature' => $group['nature'],
                    'subset' => false,
                    'financial' => (! is_null($tempFinancial) ? json_decode($tempFinancial, true) : false),
                ];
                $tempFinancial = null;

                if (array_key_exists($group['id'], $ArrGenerals)) {
                    $ArrGroups[$group['id']]['subset'] = (isset($ArrGenerals[$group['id']])) ? $ArrGenerals[$group['id']] : false;
                }
            }

            echo "<table border='1' dir='rtl'><thead>";
            echo '<tr>';
            echo '<th>کد گروه</th>';
            echo '<th>گروه</th>';
            echo '<th>کد کل</th>';
            echo '<th>کل</th>';
            echo '<th>کد معین</th>';
            echo '<th>معین</th>';
            echo '<th>کد تفصیل</th>';
            echo '<th>تفصیل</th>';
            echo '<th>Type</th>';
            echo '<th>Id</th>';
            echo '<th>Serial</th>';
            echo '</tr>';
            echo '</thead><tbody>';
            foreach ($ArrGroups as $group) {
                if ($group['subset']) {
                    foreach ($group['subset'] as $general) {
                        if ($general['subset']) {
                            foreach ($general['subset'] as $moeen) {
                                if ($moeen['subset']) {
                                    foreach ($moeen['subset'] as $preference) {
                                        echo '<tr>';
                                        echo '<td>' . $group['public_code'] . '</td>';
                                        echo '<td>' . $group['title'] . '</td>';
                                        echo '<td>' . $general['public_code'] . '</td>';
                                        echo '<td>' . $general['title'] . '</td>';
                                        echo '<td>' . $moeen['public_code'] . '</td>';
                                        echo '<td>' . $moeen['title'] . '</td>';
                                        echo '<td>' . $preference['public_code'] . '</td>';
                                        echo '<td>' . $preference['title'] . '</td>';
                                        echo '<td>' . $preference['table'] . '</td>';
                                        echo '<td>' . $preference['id'] . '</td>';
                                        echo '<td>' . $preference['serial'] . '</td>';
                                        echo '</tr>';
                                    }
                                }
                            }
                        }
                    }
                }
            }
            echo '</tbody></table>';
        } elseif ($type == 'preferences') {
            $externalClient = new ExternalServiceClient;
            try {
                $param = [
                    // "moeen_id" => 5,
                    // "per_page" => 15,
                    // "page" => 1,
                    // "q" => $request['q']
                    'branch' => $data,
                ];
                $preferencesResult = $externalClient->request('financial-levels', $param);
                $Preferences = $preferencesResult['data'];

                echo "<table border='1' dir='rtl'><thead>";
                echo '<tr>';
                echo '<th>کد تفصیل</th>';
                echo '<th>تفصیل</th>';
                echo '<th>Type</th>';
                echo '<th>Id</th>';
                echo '<th>Serial</th>';
                echo '</tr>';
                echo '</thead><tbody>';

                foreach ($Preferences as $item) {
                    echo '<tr>';
                    echo '<td>' . $item['code'] . '</td>';
                    echo '<td>' . $item['title']['fa'] . '</td>';
                    echo '<td>' . $item['details']['object_type'] . '</td>';
                    echo '<td>' . $item['details']['object'] . '</td>';
                    echo '<td>' . $item['id'] . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
            } catch (\Exception $e) {
                echo $e->getMessage();
            }
        } elseif ($type == 'moeens') {
            $lang = 'fa';
            // $items = AccountingPreference::with('Moeen.General.Group')->find(1);
            $class = ['success', 'warning', 'danger', 'primary'];
            $group_nature = ['balance_sheet' => 'ترازنامه ای', 'profit_and_loss' => 'سود و زیانی', 'law_enforcement' => 'انتظامی'];
            $public_nature = ['debtor' => 'بدهکار', 'creditor' => 'بستانکار', 'neutral' => 'خنثی'];

            $ArrGroups = [];
            $ArrGenerals = [];
            $ArrMoeens = [];
            $ArrPreference = [];
            $Groups = AccountingGroup::where('status', 1)->get();
            $Generals = AccountingGeneral::select(
                'accounting_generals.id as id',
                'accounting_generals.title_fa as title_fa',
                'accounting_generals.title_en as title_en',
                'accounting_generals.code as code',
                'accounting_generals.group as group',
                'accounting_generals.nature as nature',
                'accounting_groups.code as group_code',
            )
                ->where('accounting_generals.status', 1)
                ->leftJoin('accounting_groups', 'accounting_groups.id', 'accounting_generals.group')
                ->get();
            $Moeens = AccountingMoeen::select(
                'accounting_moeens.id as id',
                'accounting_moeens.title as title',
                'accounting_moeens.title_en as title_en',
                'accounting_moeens.currency as currency',
                'accounting_moeens.detailed_first as detailed_first',
                'accounting_moeens.detailed_second as detailed_second',
                'accounting_moeens.detailed_third as detailed_third',
                'accounting_moeens.detailed_fourth as detailed_fourth',
                'accounting_moeens.code as  code',
                'accounting_moeens.general as  general',
                'accounting_generals.code as general_code',
                'accounting_groups.code as group_code',
            )
                ->where('accounting_moeens.status', 1)
                ->leftJoin('accounting_generals', 'accounting_generals.id', 'accounting_moeens.general')
                ->leftJoin('accounting_groups', 'accounting_groups.id', 'accounting_generals.group')
                ->get();

            foreach ($Moeens as $moeen) {
                $tempPublicCode = Functions::numberToStringWithPadding($moeen['group_code'], 2) . Functions::numberToStringWithPadding($moeen['general_code'], 2) . Functions::numberToStringWithPadding($moeen['code'], 2);
                $ArrMoeens[$moeen['general']][$moeen['id']] = [
                    'id' => $moeen['id'],
                    'type' => 'moeen',
                    'public_code' => $tempPublicCode,
                    'code' => Functions::numberToStringWithPadding($moeen['code'], 2),
                    'title' => $moeen['title'],
                    'nature' => $moeen['nature'],
                    'nature_check' => $moeen['nature_check'],
                    'currency' => $moeen['currency'],
                    'detailed_first' => (! is_null($moeen['detailed_first'])) ? json_decode($moeen['detailed_first']) : false,
                    'detailed_second' => (! is_null($moeen['detailed_second'])) ? json_decode($moeen['detailed_second']) : false,
                    'detailed_third' => (! is_null($moeen['detailed_third'])) ? json_decode($moeen['detailed_third']) : false,
                    'detailed_fourth' => (! is_null($moeen['detailed_fourth'])) ? json_decode($moeen['detailed_fourth']) : false,
                    'subset' => false,
                ];
                $tempFinancial = null;

                if (array_key_exists($moeen['id'], $ArrPreference)) {
                    $ArrMoeens[$moeen['general']][$moeen['id']]['subset'] = (isset($ArrPreference[$moeen['id']])) ? $ArrPreference[$moeen['id']] : false;
                }
            }

            foreach ($Generals as $general) {
                $tempPublicCode = Functions::numberToStringWithPadding($general['group_code'], 2) . Functions::numberToStringWithPadding($general['code'], 2);
                $tempFinancial = Redis::get(2 . ':accounting:account:balance:' . $tempPublicCode);
                $ArrGenerals[$general['group']][$general['id']] = [
                    'id' => $general['id'],
                    'type' => 'general',
                    'public_code' => $tempPublicCode,
                    'code' => Functions::numberToStringWithPadding($general['code'], 2),
                    'title' => $general['title_' . $lang],
                    'nature' => $general['nature'],
                    'subset' => false,
                    'financial' => (! is_null($tempFinancial) ? json_decode($tempFinancial, true) : false),
                ];
                $tempFinancial = null;

                if (array_key_exists($general['id'], $ArrMoeens)) {
                    $ArrGenerals[$general['group']][$general['id']]['subset'] = (isset($ArrMoeens[$general['id']])) ? $ArrMoeens[$general['id']] : false;
                }
            }

            foreach ($Groups as $group) {
                $tempPublicCode = Functions::numberToStringWithPadding($group['code'], 2);
                $tempFinancial = Redis::get(2 . ':accounting:account:balance:' . $tempPublicCode);
                $ArrGroups[$group['id']] = [
                    'id' => $group['id'],
                    'type' => 'group',
                    'public_code' => $tempPublicCode,
                    'code' => Functions::numberToStringWithPadding($group['code'], 2),
                    'title' => $group['title_' . $lang],
                    'nature' => $group['nature'],
                    'subset' => false,
                    'financial' => (! is_null($tempFinancial) ? json_decode($tempFinancial, true) : false),
                ];
                $tempFinancial = null;

                if (array_key_exists($group['id'], $ArrGenerals)) {
                    $ArrGroups[$group['id']]['subset'] = (isset($ArrGenerals[$group['id']])) ? $ArrGenerals[$group['id']] : false;
                }
            }

            echo "<table border='1' dir='rtl'><thead>";
            echo '<tr>';
            echo '<th>کد گروه</th>';
            echo '<th>گروه</th>';
            echo '<th>کد کل</th>';
            echo '<th>کل</th>';
            echo '<th>کد معین</th>';
            echo '<th>معین</th>';
            echo '</tr>';
            echo '</thead><tbody>';
            foreach ($ArrGroups as $group) {
                if ($group['subset']) {
                    foreach ($group['subset'] as $general) {
                        if ($general['subset']) {
                            foreach ($general['subset'] as $moeen) {
                                echo '<tr>';
                                echo '<td>' . $group['public_code'] . '</td>';
                                echo '<td>' . $group['title'] . '</td>';
                                echo '<td>' . $general['public_code'] . '</td>';
                                echo '<td>' . $general['title'] . '</td>';
                                echo '<td>' . $moeen['public_code'] . '</td>';
                                echo '<td>' . $moeen['title'] . '</td>';
                                echo '</tr>';
                            }
                        }
                    }
                }
            }
            echo '</tbody></table>';
        } elseif ($type == 'manual_documents_sales') {
            $data = explode('.', $data);
            $result = DB::table('manual_documents')
                ->select('id', 'date', 'serial')
                ->where('branch', $data[2])
                ->whereBetween('date', [$data[0], $data[1]])
                ->where('type', 'daily_sales')
                ->get();
            echo "<table border='1' dir='rtl'>";
            if (isset($data[3]) && $data[3]) {
                echo TerminalController::designDocumentByType(false, 'header', isset($data[4]) ? $data[4] : false);
            }
            echo '<tbody>';
            foreach ($result as $md) {
                $manualDocument = AccountingController::getManualDocumentDetails($md->id);
                if (count($manualDocument['data']) > 0) {
                    foreach ($manualDocument['data'] as $item) {
                        echo TerminalController::designDocumentByType(['type' => 'سند عمومی فروش', 'serial' => $md->serial, 'date' => $md->date, 'balance' => $manualDocument['balance'], 'document' => $item], 'body', (isset($data[4]) ? $data[4] : false));
                    }
                }
            }
            echo '</tbody></table>';
        } elseif ($type == 'manual_documents_credit_debit') {
            $data = explode('.', $data);
            $result = DB::table('manual_documents')
                ->select('id', 'date', 'serial')
                ->where('branch', $data[2])
                ->whereBetween('date', [$data[0], $data[1]])
                ->where('type', 'daily_credit_debit')
                ->get();
            echo "<table border='1' dir='rtl'>";
            if (isset($data[3]) && $data[3]) {
                echo TerminalController::designDocumentByType(false, 'header', isset($data[4]) ? $data[4] : false);
            }
            echo '<tbody>';
            foreach ($result as $md) {
                $manualDocument = AccountingController::getManualDocumentDetails($md->id);
                if (count($manualDocument['data']) > 0) {
                    foreach ($manualDocument['data'] as $item) {
                        echo TerminalController::designDocumentByType(['id' => $item['id'], 'type' => 'سند عمومی دریافت پرداخت', 'serial' => $md->serial, 'date' => $md->date, 'balance' => $manualDocument['balance'], 'document' => $item], 'body', (isset($data[4]) ? $data[4] : false));
                    }
                }
            }
            echo '</tbody></table>';
        } elseif ($type == 'manual_documents_custom') {
            $data = explode('.', $data);
            $result = DB::table('manual_documents')
                ->select('id', 'date', 'serial')
                ->where('branch', $data[2])
                ->where('status', 3)
                ->whereBetween('date', [$data[0], $data[1]])
                ->whereIn('type', ['manual', 'opening', 'closing'])
                ->get();
            echo "<table border='1' dir='rtl'>";
            if (isset($data[3]) && $data[3]) {
                echo TerminalController::designDocumentByType(false, 'header', isset($data[4]) ? $data[4] : false);
            }
            echo '<tbody>';
            foreach ($result as $md) {
                $manualDocument = AccountingController::getManualDocumentDetails($md->id);
                if (count($manualDocument['data']) > 0) {
                    foreach ($manualDocument['data'] as $item) {
                        echo TerminalController::designDocumentByType(['type' => 'سند عمومی دستی', 'serial' => $md->serial, 'date' => $md->date, 'balance' => $manualDocument['balance'], 'document' => $item], 'body', (isset($data[4]) ? $data[4] : false));
                    }
                }
            }
            echo '</tbody></table>';
        } elseif ($type == 'colleague_wages') {
            $data = explode('.', $data);
            $pays = DB::table('pays')
                ->select(
                    'pays.id as id',
                    'pays.object as object',
                    'pays.account_party as account_party',
                    'pays.deadline as deadline',
                    'pays.wage as wage',
                    'pays.serial as serial'
                )
                ->where('pays.type', 'receive')
                ->where('pays.branch', 2)
                ->where('pays.wage', '>', 0)
                ->whereNotIn('pays.status', [1, 2, 5])
                ->whereNotIn('references.status', [2, 5])
                ->whereIn('pays.type_pay', ['coupon', 'contract'])
                ->whereNull('pays.group')
                ->where(function ($q) use ($data) {
                    $dateTimeStart = Jalalian::fromFormat('Y-m-d', Functions::checkDatetime($data[0], '-'))->toCarbon()->startOfDay();
                    $dateTimeEnd = Jalalian::fromFormat('Y-m-d', Functions::checkDatetime($data[1], '-'))->toCarbon()->endOfDay();
                    $q->whereBetween('references.created_at', [$dateTimeStart, $dateTimeEnd]);
                })
                ->leftJoin('references', 'references.id', 'pays.object')
                ->get();
            echo "<table border='1' dir='rtl'>";
            if (isset($data[3]) && $data[3]) {
                echo TerminalController::designDocumentByType(false, 'header', isset($data[4]) ? $data[4] : false);
            }
            echo '<tbody>';
            $j = 1;
            foreach ($pays as $item) {
                $moeen = StaticController::getMooenDetails(611304);
                $titleDescription = Redis::get('reference:' . $item->object . ':information:title:fa');
                $Financial = json_decode(Redis::get('reference:' . $item->object . ':information'), true);
                if (! $Financial || is_null($Financial['Leader']['TitleFa']) || is_null($Financial['SerialId'])) {
                    $Financial = ApiTradeController::referenceAccounting($item->id);
                    Redis::set('reference:' . $item->id . ':information', json_encode($Financial));
                }
                $supplier = DB::table('colleagues')->select('serial', 'category', 'office', 'first_name', 'last_name')->where('id', $item->account_party)->first();
                if ($supplier) {
                    $colleagueCode = StaticController::generateLevelCode('colleague', $supplier->serial, $supplier->category);
                    $colleagueName = $supplier->office . ($supplier->last_name != '' ? ' - ' . $supplier->first_name . ' ' . $supplier->last_name : '');
                } else {
                    $colleagueCode = false;
                    $colleagueName = false;
                }

                $document = [
                    'type' => 'سند کارمزد قرارداد',
                    'serial' => $j,
                    'date' => $item->deadline,
                    'document' => [
                        'moeen' => [
                            'id' => $moeen['code'],
                            'title' => $moeen['title']['fa'],
                        ],
                        'preference' => [
                            'id' => 300000201,
                            'title' => 'مهروماه',
                        ],
                        'preference_2' => false,
                        'debit' => round($item->wage / 1.1),
                        'credit' => 0,
                        'description' => 'بابت کارمزد' . ($colleagueName ? ' شرکت ' . $colleagueName . ' | ' : '') . ' رفرنس ' . (! is_null($Financial) ? ($Financial['SerialId']) . ' | ' . $Financial['Leader']['TitleFa'] : '') . ' | سند ' . $item->serial . ' | ' . $titleDescription,
                    ],
                ];
                echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));

                $document = [
                    'type' => 'سند ارزش افزوده کارمزد قرارداد',
                    'serial' => $j,
                    'date' => $item->deadline,
                    'document' => [
                        'moeen' => [
                            'id' => 111303,
                            'title' => 'ارزش افزوده خرید',
                        ],
                        'preference' => [
                            'id' => 200100348,
                            'title' => 'سازمان امور مالیاتی کشور',
                        ],
                        'preference_2' => false,
                        'debit' => ($item->wage - round($item->wage / 1.1)),
                        'credit' => 0,
                        'description' => 'بابت ارزش افزوده کارمزد ' . ($colleagueName ? ' شرکت ' . $colleagueName . ' | ' : '') . ' رفرنس ' . (! is_null($Financial) ? ($Financial['SerialId']) . ' | ' . $Financial['Leader']['TitleFa'] : '') . ' | سند ' . $item->serial . ' | ' . $titleDescription,
                    ],
                ];
                echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));

                $document = [
                    'type' => 'سند کارمزد قرارداد',
                    'serial' => $j,
                    'date' => $item->deadline,
                    'document' => [
                        'moeen' => [
                            'id' => 111201,
                            'title' => 'حسابهای دریافتنی',
                        ],
                        'preference' => [
                            'id' => $colleagueCode,
                            'title' => $colleagueName,
                        ],
                        'preference_2' => false,
                        'debit' => 0,
                        'credit' => $item->wage,
                        'description' => 'بابت کارمزد' . ($colleagueName ? ' شرکت ' . $colleagueName . ' | ' : '') . ' رفرنس ' . (! is_null($Financial) ? ($Financial['SerialId']) . ' | ' . $Financial['Leader']['TitleFa'] : '') . ' | سند ' . $item->serial . ' | ' . $titleDescription,
                    ],
                ];
                echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));

                $j = $j + 1;
            }
            echo '</tbody></table>';
        } elseif ($type == 'pays_wages') {
            $data = explode('.', $data);
            $pays = DB::table('pays')
                ->where('pays.type', 'receive')
                ->where('pays.branch', 2)
                ->where('pays.wage', '>', 0)
                ->whereNotIn('pays.status', [1, 2, 5])
                ->whereNotIn('pays.type_pay', ['coupon', 'contract'])
                ->whereNull('pays.group')
                ->where(function ($q) use ($data) {
                    $q->whereBetween('deadline', [Functions::checkDatetime($data[0], ''), Functions::checkDatetime($data[1], '')]);
                })
                ->get();
            echo "<table border='1' dir='rtl'><tbody>";
            $j = 1;
            foreach ($pays as $item) {
                echo '<tr>';
                echo '<td>' . $j++ . '</td>';
                echo '<td>' . $item->serial . '</td>';
                echo '<td>' . substr(Functions::int2DateTime($item->deadline, '/'), 0, 10) . '</td>';
                echo '<td>' . $item->type_pay . '</td>';
                echo '<td>' . $item->object_type . '</td>';
                echo '<td>' . $item->object . '</td>';
                echo '<td>' . $item->account_party_type . '</td>';
                echo '<td>' . $item->account_party . '</td>';
                echo '<td>' . $item->functor_type . '</td>';
                echo '<td>' . $item->functor_account . '</td>';
                echo '<td>' . $item->wage . '</td>';
                echo '<td>' . $item->currency_amount . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } elseif ($type == 'value_added') {
            $data = explode('.', $data);
            $startDate = Jalalian::fromFormat('Y-m-d', $data[0])->toCarbon()->format('Y-m-d');
            $endDate = Jalalian::fromFormat('Y-m-d', $data[1])->toCarbon()->format('Y-m-d');
            $Announcements = Announcement::with('items')->select('id', 'serial', 'date', 'type', 'company', 'official_series', 'value_added', 'type_value_added_transfer', 'value_added_transfer')
                ->whereNotNull('official_series')
                ->where('status', '!=', 2)
                ->whereBetween('date', [$startDate, $endDate])
                ->where('value_added', '!=', 'no')
                ->where('branch', $data[2])
                ->get();
            if (count($Announcements) > 0) {
                echo "<table border='1' dir='rtl'>";
                if (isset($data[3]) && $data[3]) {
                    echo TerminalController::designDocumentByType(false, 'header', isset($data[4]) ? $data[4] : false);
                }
                echo '<tbody>';
                $j = 0;
                foreach ($Announcements as $item) {
                    $item_json = $item->items;
                    $supplier = DB::table('colleagues')->select('serial', 'category', 'office', 'first_name', 'last_name')->where('id', $item->company)->first();
                    if ($supplier) {
                        $colleagueCode = StaticController::generateLevelCode('colleague', $supplier->serial, $supplier->category);
                        $colleagueName = $supplier->office . ($supplier->last_name != '' ? ' - ' . $supplier->first_name . ' ' . $supplier->last_name : '');
                    } else {
                        $colleagueCode = false;
                        $colleagueName = false;
                    }
                    foreach ($item_json as $ij) {
                        if ($item['type'] == 'payment') {
                            if ($item['value_added'] != 'combined') {
                                $ValueAdded = $ij->value_added;
                                if ($ValueAdded > 0) {
                                    if ($item->type_value_added_transfer == 'percent') {
                                        $valueAddedTransfer = ($ValueAdded / 100) * $item->value_added_transfer;
                                    } else {
                                        $valueAddedTransfer = $item->value_added_transfer;
                                    }
                                    $document = [
                                        'type' => 'سند عمومی ارزش افزوده',
                                        'serial' => $j += 1,
                                        'date' => \Morilog\Jalali\Jalalian::forge($item['date'])->format('Y-m-d'),
                                        'document' => [
                                            'moeen' => [
                                                'id' => 111201,
                                                'title' => 'حسابهای دریافتنی',
                                            ],
                                            'preference' => [
                                                'id' => $colleagueCode,
                                                'title' => $colleagueName,
                                            ],
                                            'preference_2' => false,
                                            'debit' => round($ValueAdded),
                                            'credit' => 0,
                                            'description' => 'سند ارزش افزوده فاکتور شماره ' . ($item['id'] + 10_000) . (! is_null($item->official_series) ? ' - رسمی ' . ($item->official_series + 1000) : ''),

                                        ],
                                    ];
                                    echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));

                                    $document = [
                                        'type' => 'سند عمومی ارزش افزوده',
                                        'serial' => $j,
                                        'date' => \Morilog\Jalali\Jalalian::forge($item['date'])->format('Y-m-d'),
                                        'document' => [
                                            'moeen' => [
                                                'id' => 211206,
                                                'title' => 'مالیات ارزش افزوده فروش',
                                            ],
                                            'preference' => [
                                                'id' => 200100348,
                                                'title' => 'سازمان امور مالیاتی کشور',
                                            ],
                                            'preference_2' => false,
                                            'debit' => 0,
                                            'credit' => round($valueAddedTransfer),
                                            'description' => 'سند ارزش افزوده فاکتور شماره ' . ($item['id'] + 10_000) . (! is_null($item->official_series) ? ' - رسمی ' . ($item->official_series + 1000) : '') . ' | ' . $colleagueName,
                                        ],
                                    ];
                                    echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));

                                    $document = [
                                        'type' => 'سند عمومی ارزش افزوده',
                                        'serial' => $j,
                                        'date' => \Morilog\Jalali\Jalalian::forge($item['date'])->format('Y-m-d'),
                                        'document' => [
                                            'moeen' => [
                                                'id' => 211207,
                                                'title' => 'کنترل فروش داخلی',
                                            ],
                                            'preference' => [
                                                'id' => 120000001,
                                                'title' => 'فروش اسکان مسافرین داخلی',
                                            ],
                                            'preference_2' => [
                                                'id' => 400010010,
                                                'title' => 'رفرنس 10010',
                                            ],
                                            'debit' => 0,
                                            'credit' => round(round($ValueAdded) - round($valueAddedTransfer)),
                                            'description' => 'سند ارزش افزوده فاکتور شماره ' . ($item['id'] + 10_000) . (! is_null($item->official_series) ? ' - رسمی ' . ($item->official_series + 1000) : '') . ' | ' . $colleagueName,
                                        ],
                                    ];
                                    echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));
                                }
                            } else {
                                $ValueAdded = $ij->value_added;
                                if ($ValueAdded > 0) {
                                    if ($item->type_value_added_transfer == 'percent') {
                                        $valueAddedTransfer = ($ValueAdded / 100) * $item->value_added_transfer;
                                    } else {
                                        $valueAddedTransfer = $item->value_added_transfer;
                                    }
                                    if ($ValueAdded > 0) {
                                        $document = [
                                            'type' => 'سند عمومی ارزش افزوده',
                                            'serial' => $j += 1,
                                            'date' => \Morilog\Jalali\Jalalian::forge($item['date'])->format('Y-m-d'),
                                            'document' => [
                                                'moeen' => [
                                                    'id' => 211207,
                                                    'title' => 'کنترل فروش داخلی',
                                                ],
                                                'preference' => [
                                                    'id' => 120000001,
                                                    'title' => 'فروش اسکان مسافرین داخلی',
                                                ],
                                                'preference_2' => [
                                                    'id' => 400010010,
                                                    'title' => 'رفرنس 10010',
                                                ],
                                                'debit' => round($valueAddedTransfer),
                                                'credit' => 0,
                                                'description' => 'سند ارزش افزوده فاکتور شماره ' . ($item['id'] + 10_000) . (! is_null($item->official_series) ? ' - رسمی ' . ($item->official_series + 1000) : '') . ' | ' . $colleagueName,
                                            ],
                                        ];
                                        echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));

                                        $document = [
                                            'type' => 'سند عمومی ارزش افزوده',
                                            'serial' => $j,
                                            'date' => \Morilog\Jalali\Jalalian::forge($item['date'])->format('Y-m-d'),
                                            'document' => [
                                                'moeen' => [
                                                    'id' => 211206,
                                                    'title' => 'مالیات ارزش افزوده فروش',
                                                ],
                                                'preference' => [
                                                    'id' => 200100348,
                                                    'title' => 'سازمان امور مالیاتی کشور',
                                                ],
                                                'preference_2' => false,
                                                'debit' => 0,
                                                'credit' => round($valueAddedTransfer),
                                                'description' => 'سند ارزش افزوده فاکتور شماره ' . ($item['id'] + 10_000) . (! is_null($item->official_series) ? ' - رسمی ' . ($item->official_series + 1000) : '') . ' | ' . $colleagueName,
                                            ],
                                        ];
                                        echo TerminalController::designDocumentByType($document, 'body', (isset($data[4]) ? $data[4] : false));
                                    }
                                }
                            }
                        }
                    }
                }
                echo '</tbody></table>';
            }
        } elseif ($type == 'references') {
            $data = explode('.', $data);
            $result = Reference::where(function ($q) use ($data) {
                $dateTimeStart = Jalalian::fromFormat('Y-m-d', Functions::checkDatetime($data[0], '-'))->toCarbon()->startOfDay();
                $dateTimeEnd = Jalalian::fromFormat('Y-m-d', Functions::checkDatetime($data[1], '-'))->toCarbon()->endOfDay();
                $q->whereBetween('created_at', [$dateTimeStart, $dateTimeEnd]);
            })
                ->where('customer', '!=', null)
                ->whereNotIn('status', [2, 5])
                ->orderBy('id', 'DESC')
                ->where('branch', $data[2])
                ->pluck('id');
            if (count($result) > 0) {
                echo "<table border='1' dir='rtl'>";
                echo '<tbody>';
                foreach ($result as $item) {
                    $financial = ApiTradeController::referenceAccounting($item);
                    echo '<tr>';
                    echo '<td>' . $financial['FactorId'] . '</td>';
                    echo '<td>' . $financial['Operator']['Id'] . '</td>';
                    echo '<td>' . $financial['Operator']['Sex'] . '</td>';
                    echo '<td>' . $financial['Operator']['Title'] . '</td>';
                    echo '<td>' . $financial['Route'] . '</td>';
                    echo '<td>' . $financial['Income'] . '</td>';
                    echo '<td>' . $financial['Status'] . '</td>';
                    echo '<td>' . $financial['CreatedAt'] . '</td>';
                    foreach ($financial['Financial'] as $financialItem) {
                        echo '<td>' . $financialItem . '</td>';
                    }
                    echo '</tr>';
                }
                echo '</tbody></table>';
            }
        } elseif ($type == 'error_reservation') {
            $result = ReservationController::staticGetErrorDetails();
            echo '<table><thead><tr><td>ردیف</td><td>کد خطا</td><td>عنوان</td><td>راه حل</td></tr></thead><tbody>';
            $i = 1;
            foreach ($result as $key => $item) {
                echo '<tr>';
                echo '<td>' . $i . '</td>';
                echo '<td>' . $key . '</td>';
                echo '<td>' . $item['title'] . '</td>';
                echo '<td>' . $item['solution'] . '</td>';
                echo '</tr>';
                $i++;
            }
        } elseif ($type == 'hubAnalysis') {
            $HubController = new HubController;
            $result = json_decode($HubController->hubAnalysis(), true)['payload'];
            echo '<table><thead><tr><td>ردیف</td>
            <td>فروردین</td>
            <td>اردیبهشت</td>
            <td>خرداد</td>
            <td>تیر</td>
            <td>مرداد</td>
            <td>شهریور</td>
            <td>مهر</td>
            <td>آبان</td>
            <td>آذر</td>
            <td>دی</td>
            <td>بهمن</td>
            <td>اسفند</td>
            </tr></thead><tbody>';
            $i = 1;
            foreach ($result['years'] as $key => $year) {
                echo '<tr><td colspan="5"><b>' . $key . '</b></td></tr>';
                foreach ($year['suppliers'] as $items) {
                    echo '<tr><td colspan="5"><b>' . $items['id'] . ' - ' . $items['title'] . '</b></td></tr>';
                    foreach ($result as $key => $item) {
                        echo '<tr>';
                        echo '<td>' . $i . '</td>';
                        echo '<td>' . $key . '</td>';
                        echo '<td>' . $item['title'] . '</td>';
                        echo '<td>' . $item['solution'] . '</td>';
                        echo '</tr>';
                        $i++;
                    }
                }
                foreach ($year['system_suppliers'] as $keyY => $items) {
                    echo '<tr><td colspan="5"><b>' . $key . '</b></td></tr>';
                    foreach ($result as $key => $item) {
                        echo '<tr>';
                        echo '<td>' . $i . '</td>';
                        echo '<td>' . $key . '</td>';
                        echo '<td>' . $item['title'] . '</td>';
                        echo '<td>' . $item['solution'] . '</td>';
                        echo '</tr>';
                        $i++;
                    }
                }
            }
        } else {
            echo 'No data found!';
        }
    }

    /**
     * منوی گزینه‌های کنسول بعد از ورود موفق. این متد فقط صفحه‌ی پوسته (shell)
     * را با وضعیت اولیه (منو) رندر می‌کند؛ تعامل بعدی از طریق runMenuOption
     * (بدون رفرش صفحه) انجام می‌شود.
     */
    public function consoleAutomation(Request $request)
    {
        // بارگذاری تازه‌ی صفحه همیشه از منوی اصلی شروع می‌شود، نه از وسط یک قدم قبلی
        session(['console_step' => 'menu']);
        session()->forget('console_cache_title');

        return response()->view('console', [
            'mode' => 'menu',
            'clientIp' => getIp(),
            'operatorName' => session('console_operator_name'),
            'initialState' => [
                'status' => true,
                'lines'  => ['Please choose one of the options below to continue.'],
                'next'   => $this->mainMenuNext(),
            ],
        ]);
    }

    private const MENU_OPTIONS = [
        ['key' => '1', 'label' => 'Update system cache'],
        ['key' => '2', 'label' => 'Get basic system information'],
        ['key' => '3', 'label' => 'Update Cron items'],
    ];

    /**
     * تمام مقادیر معتبر $title در TerminalController::updateCache — همان چیزی
     * که گزینه‌ی «۱- Update system cache» از آن انتخاب می‌شود. لیست از خودِ
     * updateCache استخراج شده (هر شاخه‌ی elseif ($title == '...')). برخی از
     * این عملیات (مثل redis_flush_all/cache_flush) مخرب و برخی دیگر واقعاً
     * پیامک/ایمیل/پیام بله ارسال می‌کنند — با احتیاط استفاده شود؛ حالا این
     * منو فقط پشت ورود OTP اپراتور ادمین در دسترس است، نه رمز مشترک قدیمی.
     */
    private const CACHE_TITLES = [
        'add_log_test',
        'pledgers',
        'information',
        'reference_accounting',
        'reference_accounting_delete',
        'reference_item',
        'reference_items',
        'financial',
        'pays',
        'pay',
        'payByData',
        'incomes',
        'products',
        'accommodations',
        'accommodation',
        'deleteCacheDomain',
        'hotels_details_all',
        'hotels_details',
        'airline',
        'airlines',
        'flash_all_keys',
        'country',
        'countries',
        'services',
        'moeens',
        'moeen',
        'airport',
        'colleague',
        'colleagues',
        'credit_sign',
        'updateSnappTripMappingRoom',
        'confirmBookSnapptrip',
        'referenceAccounting',
        'commitment',
        'set_test',
        'test',
        'account_bill',
        'redis_flush_all',
        'ravis_agency',
        'announcement_calculation',
        'test_sms_dispatch',
        'test_mail_dispatch',
        'test_sms',
        'test_telegram',
        'test_email',
        'redis_flush',
        'cache_flush',
        'cron',
        'update_date_pay_contract',
        'update_income_by_id',
        'get_server_time',
        'update_cache_front',
        'update_cache_b2c',
        'generate_keys',
        'upload_directory_s3',
        'download_zipped_uploads',
        'deleteCacheByKey',
        'showCacheByKey',
        'getFinancialPasts',
        'updateOperatorInTickets',
        'completeOnlinePurchaseProcess',
        'ota_cache',
        'config_clear',
        'nira_check',
    ];

    /**
     * کش داخلی پرواز از کنسول وب (جایی که دستور php در دسترس نیست): مقدار = همان آرگومان‌های
     * «php artisan ota-cache»، مثلاً «check»، «migrate»، «discover account=50»،
     * «refresh account=50 route=THR-MHD date=2026-12-10 limit=5»، «search route=THR-MHD date=2026-12-10 branch=1 compare».
     * فقط عمل‌ها و گزینه‌های همان دستور پذیرفته می‌شوند. خروجی = متن چندخطی دستور.
     */
    private static function runOtaCache(string $value): string
    {
        $tokens = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        $action = strtolower((string) array_shift($tokens));
        $actions = ['1', '0', 'setup', 'check', 'migrate', 'start', 'status', 'discover', 'refresh', 'search', 'dispatch', 'cleanup', 'flush-stats'];
        if (! in_array($action, $actions, true)) {
            return 'usage: ' . implode('|', $actions) . ' [account=ID] [route=THR-MHD] [date=Y-m-d] [branch=1] [limit=5] [sync] [compare]';
        }

        $params = ['action' => $action];
        foreach ($tokens as $token) {
            [$name, $val] = array_pad(explode('=', $token, 2), 2, null);
            $name = strtolower($name);
            if (in_array($name, ['account', 'route', 'date', 'limit', 'branch'], true) && $val !== null && $val !== '') {
                $params['--' . $name] = $val;
            } elseif (in_array($name, ['sync', 'compare'], true)) {
                $params['--' . $name] = true;
            } else {
                return "unknown option: {$token}";
            }
        }
        // از وب، حجم کار هم‌زمان با درخواست کم بماند
        if ($action === 'refresh' && ! isset($params['--limit'])) {
            $params['--limit'] = 5;
        }
        if ($action === 'discover' && isset($params['--account'])) {
            $params['--sync'] = true;
        }

        \Illuminate\Support\Facades\Artisan::call('ota-cache', $params);

        return trim(\Illuminate\Support\Facades\Artisan::output());
    }

    /**
     * آزمایش نیرا V2: مقدار = آرگومان‌های «php artisan nira:check»، مثلاً «accounts»،
     * «availability airline=VR route=THR-MHD date=2026-12-20», «etr airline=VR ticket=… raw».
     */
    private static function runNiraCheck(string $value): string
    {
        $tokens = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        $action = strtolower((string) array_shift($tokens));
        $actions = ['test-on', 'test-off', 'test-log', 'accounts', 'availability', 'fare', 'flights', 'classes', 'foreign', 'rt', 'etr', 'penalty', 'book-test', 'cancel'];
        if (! in_array($action, $actions, true)) {
            return 'usage: ' . implode('|', $actions) . ' [account=ID | airline=VR branch=1] [route=THR-MHD] [date=Y-m-d] [flight=] [class=] [pnr=] [ticket=] [first= last= gender= birth= national-code= mobile= confirm keep] [raw]';
        }

        $params = ['action' => $action];
        foreach ($tokens as $token) {
            [$name, $val] = array_pad(explode('=', $token, 2), 2, null);
            $name = strtolower($name);
            if (in_array($name, ['account', 'airline', 'branch', 'route', 'date', 'flight', 'class', 'pnr', 'ticket', 'first', 'last', 'gender', 'birth', 'national-code', 'passport', 'country', 'expiry', 'mobile', 'minutes', 'limit'], true) && $val !== null && $val !== '') {
                $params['--' . $name] = $val;
            } elseif (in_array($name, ['raw', 'confirm', 'keep'], true)) {
                $params['--' . $name] = true;
            } else {
                return "unknown option: {$token}";
            }
        }

        \Illuminate\Support\Facades\Artisan::call('nira:check', $params);

        return trim(\Illuminate\Support\Facades\Artisan::output());
    }

    /** نام جاب‌های شناخته‌شده‌ی زیرمجموعه‌ی $title == 'cron' در updateCache (مقدار $data برای آن). */
    private const CRON_JOBS = [
        'callcenter',
        'createManualDocuments',
        'notifyBeforeTrip',
        'marketRate',
        'announcementCalculation',
        'colleaguesGeneralBilling',
        'colleaguesGeneralBillingDelete',
        'signCredit',
        'getActiveRoute',
        'changeApprovedFlightRateToCorrectData',
        'checkStorageMedia',
        'sotrageZeroByte',
        'checkDbMedia',
        'setTempDetails',
        'setAlpha3Code',
        'hubWageCalculation',
        'checkHubReservation',
        'updateAccommodationFacilities',
        'updateAirplusMappedAccommodation',
        'updateSepehrMappedAccommodation',
        'updateSnapptripMappedAccommodation',
        'updateAccommodationMinPrice',
        'updateSnapptripMappedAccommodationRooms',
        'updateTportMappedAccommodationRooms',
        'deleteDuplicateSnapptripRooms',
        'updateSnapptripMappedAccommodationPolicies',
        'updateAirlineActiveRoute',
    ];

    private function mainMenuNext(): array
    {
        return ['type' => 'menu', 'options' => self::MENU_OPTIONS, 'endpoint' => '/console'];
    }

    /**
     * تنها endpoint تعامل بعد از ورود (POST /console — همان URL صفحه، نه یک
     * روت جدا). چون همه‌ی قدم‌ها (منوی اصلی، انتخاب title، وارد کردن value)
     * از همین یک URL رد می‌شوند، مرحله‌ی جاری از session («console_step»)
     * خوانده می‌شود، نه از مسیر URL.
     */
    public function runMenuOption(Request $request)
    {
        $step = session('console_step', 'menu');

        return match ($step) {
            'cache_title' => $this->selectCacheTitle($request),
            'cache_value' => $this->runCacheAction($request),
            default       => $this->runMainMenu($request),
        };
    }

    /**
     * قدم منوی اصلی.
     *  1 → منوی انتخاب title (از CACHE_TITLES)
     *  2 → اطلاعات پایه‌ی سیستم (بی‌خطر، مستقیم اجرا می‌شود)
     *  3 → میان‌بر: مستقیم می‌رود روی زیرمنوی نام جاب‌های cron
     */
    private function runMainMenu(Request $request)
    {
        $option = (string) $request->get('option');

        // کوکی 'authenticated' امضاشده و HttpOnly است، پس فقط سرور می‌تواند
        // پاکش کند — به همین دلیل exit یک فرمان کاملاً سمت کلاینت نیست و از
        // همین قدم منوی اصلی رد می‌شود.
        if (strtolower($option) === 'exit') {
            cookie()->queue(cookie()->forget('authenticated'));
            session()->flush();

            return response()->json([
                'status'   => true,
                'lines'    => ['Signed out.'],
                'next'     => ['type' => 'done'],
                'redirect' => '/console/auth',
            ]);
        }

        if ($option === '2') {
            return response()->json([
                'status' => true,
                'lines'  => [
                    'PHP: ' . PHP_VERSION,
                    'Laravel: ' . app()->version(),
                    'Environment: ' . app()->environment(),
                    'Server time: ' . now()->toDateTimeString(),
                    'Host IP: ' . getHostIp(),
                    'Client IP: ' . getIp(),
                    'DB connection: ' . config('database.default'),
                ],
                'next' => $this->mainMenuNext(),
            ]);
        }

        if ($option === '1') {
            session(['console_step' => 'cache_title']);

            return response()->json([
                'status' => true,
                'lines'  => ['Select a cache title:'],
                'next'   => [
                    'type'    => 'menu',
                    'options' => collect(self::CACHE_TITLES)->sort()->values()
                        ->map(fn($t) => ['key' => $t, 'label' => $t])->all(),
                    'endpoint' => '/console',
                ],
            ]);
        }

        if ($option === '3') {
            session(['console_step' => 'cache_value', 'console_cache_title' => 'cron']);

            return response()->json([
                'status' => true,
                'lines'  => ['Select a cron job to run:'],
                'next'   => [
                    'type'    => 'menu',
                    'options' => collect(self::CRON_JOBS)
                        ->map(fn($j) => ['key' => $j, 'label' => $j])->all(),
                    'endpoint' => '/console',
                ],
            ]);
        }

        return response()->json([
            'status' => false,
            'lines'  => ["Unknown option: {$option}"],
            'next'   => $this->mainMenuNext(),
        ]);
    }

    /**
     * قدم اول گزینه‌ی «Update system cache»: title انتخاب‌شده را اعتبارسنجی
     * می‌کند (فقط مقادیر شناخته‌شده‌ی CACHE_TITLES، تا هرچیز دلخواهی قابل
     * تزریق نباشد) و آن را در session نگه می‌دارد تا در قدم بعد به همراه
     * value واقعی اجرا شود.
     */
    private function selectCacheTitle(Request $request)
    {
        $title = (string) $request->get('option');

        if (! in_array($title, self::CACHE_TITLES, true)) {
            session(['console_step' => 'menu']);

            return response()->json([
                'status' => false,
                'lines'  => ["Unknown cache title: {$title}"],
                'next'   => $this->mainMenuNext(),
            ]);
        }

        session(['console_step' => 'cache_value', 'console_cache_title' => $title]);

        return response()->json([
            'status' => true,
            'lines'  => ["Title: {$title}"],
            'next'   => [
                'type'     => 'text',
                'endpoint' => '/console',
                'placeholder' => "value / id for {$title}",
            ],
        ]);
    }

    /**
     * قدم دوم: مقدار (value/id یا نام جاب کرون) را می‌گیرد و
     * TerminalController::updateCache([$title], [$value]) را واقعاً اجرا
     * می‌کند. هر اجرا با هویت اپراتور لاگین‌کرده لاگ می‌شود (ردیابی/accountability).
     */
    private function runCacheAction(Request $request)
    {
        $title = session('console_cache_title');

        if (! $title || ! in_array($title, self::CACHE_TITLES, true)) {
            session(['console_step' => 'menu']);

            return response()->json([
                'status' => false,
                'lines'  => ['No cache title selected. Choose option 1 first.'],
                'next'   => $this->mainMenuNext(),
            ]);
        }

        $value = (string) ($request->get('value') ?? $request->get('option') ?? '');

        try {
            $result = self::updateCache([$title], [$value]);
            if ($title === 'ota_cache' || $title === 'config_clear' || $title === 'nira_check') {
                // خروجی چندخطی دستور، خط‌به‌خط
                $lines = array_merge(["OK — {$title}({$value}) executed."], array_slice(explode("
", (string) $result), 0, 300));
            } else {
                $resultLine = is_null($result) ? '(no return value)' : json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                $lines = ["OK — {$title}({$value}) executed.", mb_substr((string) $resultLine, 0, 1500)];
            }
            $ok = true;
        } catch (\Throwable $e) {
            $lines = [
                "Error running {$title}({$value}): " . $e->getMessage(),
                "Error for file " . $e->getFile() . ':' . $e->getLine(),
            ];
            $ok = false;
        }

        session(['console_step' => 'menu']);
        session()->forget('console_cache_title');

        return response()->json([
            'status' => $ok,
            'lines'  => $lines,
            'next'   => $this->mainMenuNext(),
        ]);
    }

    /**
     * قدم اول ورود اپراتورهای ادمین به کنسول: دریافت شماره موبایل، بررسی
     * اینکه متعلق به یک اپراتور فعال با is_admin=1 است، تولید کد یکبارمصرف
     * و ارسال آن از طریق ربات بله (BotSubscriptionService).
     *
     * برای جلوگیری از افشای اینکه کدام شماره‌ها ادمین سیستم هستند (user
     * enumeration)، پیام برگشتی صرف‌نظر از وجود/معتبر بودن اپراتور یکسان است.
     *
     * از داخل authenticate() صدا زده می‌شود — روت جداگانه‌ای ندارد؛ همه‌ی
     * قدم‌های ورود (موبایل/کد/رمز) از همان POST /console/auth رد می‌شوند.
     */
    private function requestConsoleOtp(Request $request)
    {
        $request->validate(['mobile' => 'required|string|max:20']);

        // فرمت ورودی: "09120048556" (پلتفرم پیش‌فرض) یا "09120048556:1" (تلگرام) / "09120048556:2" (بله)
        $rawMobile = (string) $request->get('mobile');
        $platform  = 'telegram';
        if (str_contains($rawMobile, ':')) {
            [$rawMobile, $platformCode] = explode(':', $rawMobile, 2);
            $platform = match (trim($platformCode)) {
                '1'     => 'telegram',
                '2'     => 'bale',
                default => $platform,
            };
        }

        $mobile = $this->normalizeConsoleMobile($rawMobile);

        $genericMessage = 'If this number belongs to a system admin and is linked to bot provider, a login code was sent to it.';

        // ضد سوءاستفاده: تلاش‌های الگودار/زیاد روی این شماره یا IP، IP را موقتاً بن می‌کند
        if (OtpFraudGuard::trip(getIp(), $mobile)) {
            return response()->json([
                'status' => false,
                'lines'  => ['Access temporarily restricted due to unusual activity.'],
                'next'   => ['type' => 'mobile', 'endpoint' => '/console/auth'],
            ]);
        }

        $operator = Operator::where('mobile', $mobile)
            ->where('is_admin', 1)
            ->where('status', 1)
            ->first();

        if ($operator) {
            $code = (string) random_int(100000, 999999);
            $operator->update(['otp' => $code, 'otp_issuing' => now()]);

            try {
                // operators.branch یک رشته‌ی JSON آرایه‌ای است (مثلاً "[0]")؛ طبق قرارداد
                // موجود در کد (نگاه کنید به SupportController) اولین عضو آن گرفته می‌شود.
                $branch = 1;

                app(BotSubscriptionService::class)->sendOtp($branch, $platform, $mobile, $code, 5);
                session([
                    'console_otp_operator_id' => $operator->id,
                    'console_otp_mobile'      => $mobile,
                ]);
            } catch (SubscriptionNotFoundException $e) {
                // حساب بله این اپراتور هنوز متصل/تایید نشده — کد صادر نشد، پیام عمومی همچنان نمایش داده می‌شود
                Log::warning('Console OTP: operator has no verified bot provider subscription', ['operator_id' => $operator->id]);
            } catch (\Throwable $e) {
                Log::error('Console OTP via bot provider failed', ['operator_id' => $operator->id, 'error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'status' => true,
            'lines'  => [$genericMessage],
            'next'   => ['type' => 'otp', 'endpoint' => '/console/auth'],
        ]);
    }

    /**
     * تنها endpoint ورود (POST /console/auth). نوع فیلد ارسالی مشخص می‌کند
     * کدام قدم است — نه URL جداگانه: 'mobile' → ارسال کد، 'otp' → تایید کد،
     * 'password' → مسیر break-glass با رمز مشترک.
     */
    public function authenticate(Request $request)
    {
        if ($request->filled('otp')) {
            return $this->authenticateByOtp($request);
        }

        if ($request->filled('mobile')) {
            return $this->requestConsoleOtp($request);
        }

        $configuredPassword = (string) config('console.password');
        $submittedPassword = (string) $request->get('password');

        // fail-closed: اگر رمز در env تنظیم نشده باشد، هیچ رمزی پذیرفته نمی‌شود
        $isValid = $configuredPassword !== '' && hash_equals($configuredPassword, $submittedPassword);

        if ($isValid) {
            // بدون هویت اپراتور مشخص (ورود با رمز مشترک break-glass)؛ برای لاگ‌ها متمایز می‌شود
            session(['console_operator_id' => null, 'console_operator_name' => 'master-password']);

            return $this->grantConsoleAccess($request);
        }

        return response()->json([
            'status' => false,
            'lines'  => ['Invalid password'],
            'next'   => ['type' => 'password', 'endpoint' => '/console/auth'],
        ]);
    }

    /**
     * قدم دوم ورود با OTP: کد واردشده در برابر operators.otp (که در
     * requestConsoleOtp صادر شده) با مهلت ۵ دقیقه بررسی می‌شود. شناسه‌ی
     * اپراتور از session خوانده می‌شود، نه از ورودی کاربر، تا کاربر نتواند
     * OTP یک اپراتور دیگر را حدس بزند.
     */
    private function authenticateByOtp(Request $request)
    {
        $operatorId = session('console_otp_operator_id');

        $operator = $operatorId
            ? Operator::where('id', $operatorId)->where('is_admin', 1)->where('status', 1)->first()
            : null;

        $isValid = $operator
            && $operator->otp
            && hash_equals((string) $operator->otp, (string) $request->get('otp'))
            && $operator->otp_issuing
            && ! $operator->otp_issuing->addMinutes(5)->isPast();

        if ($isValid) {
            $operator->update(['otp' => null, 'otp_issuing' => null]);
            session()->forget(['console_otp_operator_id', 'console_otp_mobile']);

            // هویت اپراتور برای لاگ‌گیری/accountability اقدامات بعدی داخل کنسول نگه داشته می‌شود
            session([
                'console_operator_id'   => $operator->id,
                'console_operator_name' => trim($operator->first_name . ' ' . $operator->last_name),
            ]);

            SystemLog::dispatch(['type' => 'ConsoleLogin', 'data' => $operator->id . '|' . trim($operator->first_name . ' ' . $operator->last_name), 'goal' => $operator->id]);

            return $this->grantConsoleAccess($request);
        }

        return response()->json([
            'status' => false,
            'lines'  => ['Invalid or expired code'],
            'next'   => ['type' => 'otp', 'endpoint' => '/console/auth'],
        ]);
    }

    /**
     * کوکی امضاشده‌ی 'authenticated' را صادر می‌کند و به مقصد قبلی (در صورت
     * وجود و داخلی‌بودن) یا صفحه‌ی کنسول ریدایرکت می‌کند. برگشتی JSON است؛
     * ریدایرکت واقعی روی کلاینت (JS) بعد از نمایش پیام موفقیت انجام می‌شود.
     */
    private function grantConsoleAccess(Request $request)
    {
        // 3000 دقیقه ≈ ۵۰ ساعت
        cookie()->queue(cookie('authenticated', 'granted', 3000, '/', null, null, true, false, 'Strict'));
        cookie()->queue(cookie()->forget('outputs'));

        $intended = $request->cookie('intended');
        // فقط مسیرهای داخلی همین اپ مجازند تا از open-redirect جلوگیری شود
        $redirect = ($intended && parse_url($intended, PHP_URL_HOST) === $request->getHost())
            ? $intended
            : '/console';

        return response()->json([
            'status'   => true,
            'lines'    => ['Access granted.'],
            'next'     => ['type' => 'done'],
            'redirect' => $redirect,
        ]);
    }

    /**
     * نرمال‌سازی شماره موبایل به فرمت داخلی (09xxxxxxxxx) — مطابق
     * BotSubscriptionService::normalizeMobile تا با مقدار ذخیره‌شده در
     * bot_subscribers/operators تطبیق پیدا کند.
     */
    private function normalizeConsoleMobile(string $mobile): string
    {
        $mobile = preg_replace('/\D/', '', $mobile) ?? '';

        if (str_starts_with($mobile, '98')) {
            $mobile = '0' . substr($mobile, 2);
        } elseif (str_starts_with($mobile, '9') && strlen($mobile) === 10) {
            $mobile = '0' . $mobile;
        }

        return $mobile;
    }

    public static function designDocumentByType($document = false, $goal = 'body', $type = false)
    {
        $return = false;
        if ($goal == 'body') {
            if ($type == 'sepidar') {
                $return .= '<tr>';
                $return .= '<td>VoucherItem</td>';
                $return .= '<td>' . $document['serial'] + 1000 . '</td>';
                $return .= '<td>' . Functions::int2DateTime(str_replace(['/', '-'], '', $document['date']), '/') . '</td>';
                $return .= '<td>' . $document['type'] . '</td>';
                $return .= '<td>' . $document['document']['moeen']['id'] . '</td>';
                $return .= '<td>' . ($document['document']['preference'] ? $document['document']['preference']['id'] : '') . '</td>';
                $return .= '<td>' . $document['document']['debit'] . '</td>';
                $return .= '<td>' . $document['document']['credit'] . '</td>';
                $return .= '<td>' . $document['document']['description'] . '</td>';
                $return .= '<td>' . (isset($document['document']['preference_2']) && $document['document']['preference_2'] ? $document['document']['preference_2']['title'] : '') . '</td>';
                $return .= '<td></td>';
                $return .= '<td>SG.Accounting.VoucherManagement.Common.DsVoucher, SG.Accounting.VoucherManagement.Common, Version=1.0.0.0, Culture=neutral, PublicKeyToken=null</td>';
                $return .= '<td>1</td>';
                $return .= '</tr>';
            } elseif ($type == 'airplus') {
                $return .= '<tr>';
                $return .= '<td>coffer</td>';
                $return .= '<td>' . $document['serial'] + 1000 . '</td>';
                $return .= '<td>' . Functions::int2DateTime(str_replace(['/', '-'], '', $document['date']), '/') . '</td>';
                $return .= '<td>' . $document['document']['moeen']['id'] . '</td>';
                $return .= '<td>' . ($document['document']['preference'] ? $document['document']['preference']['id'] : '') . '</td>';
                $return .= '<td>' . (isset($document['document']['preference_2']) && $document['document']['preference_2'] ? $document['document']['preference_2']['title'] : '') . '</td>';
                $return .= '<td>' . $document['document']['debit'] . '</td>';
                $return .= '<td>' . $document['document']['credit'] . '</td>';
                $return .= '<td>' . $document['document']['description'] . '</td>';
                $return .= '<td>' . (isset($document['id']) ? $document['id'] : '') . '</td>';
                $return .= '</tr>';
            } else {
                $return .= '<tr>';
                $return .= '<td>' . $document['serial'] + 1000 . '</td>';
                $return .= '<td>' . Functions::int2DateTime(str_replace(['/', '-'], '', $document['date']), '/') . '</td>';
                $return .= '<td>' . $document['document']['moeen']['id'] . '</td>';
                $return .= '<td>' . $document['document']['moeen']['title'] . '</td>';
                $return .= '<td>' . ($document['document']['preference'] ? $document['document']['preference']['id'] : '') . '</td>';
                $return .= '<td>' . ($document['document']['preference'] ? $document['document']['preference']['title'] : '') . '</td>';
                $return .= '<td>' . (isset($document['document']['preference_2']) && $document['document']['preference_2'] ? $document['document']['preference_2']['id'] : '') . '</td>';
                $return .= '<td>' . (isset($document['document']['preference_2']) && $document['document']['preference_2'] ? $document['document']['preference_2']['title'] : '') . '</td>';
                $return .= '<td>' . $document['document']['debit'] . '</td>';
                $return .= '<td>' . $document['document']['credit'] . '</td>';
                $return .= '<td>' . $document['document']['description'] . '</td>';
                if (isset($document['balance'])) {
                    $return .= '<td style="background:gray;">' . $document['balance']['debit_balance'] . '</td>';
                    $return .= '<td style="background:gray;">' . $document['balance']['credit_balance'] . '</td>';
                }
                $return .= '</tr>';
            }
        } elseif ($goal == 'header') {
            if ($type == 'sepidar') {
                $return .= '<head>';
                $return .= '<tr>';
                $return .= '<th>نوع قلم</th>';
                $return .= '<th>سند حسابداري شماره سند</th>';
                $return .= '<th>سند حسابداري تاريخ</th>';
                $return .= '<th>سند حسابداري توضيحات كل سند</th>';
                $return .= '<th>اقلام سند حسابداري كد معين</th>';
                $return .= '<th>اقلام سند حسابداري كد تفصيلي</th>';
                $return .= '<th>اقلام سند حسابداري بدهكار</th>';
                $return .= '<th>اقلام سند حسابداري بستانكار</th>';
                $return .= '<th>اقلام سند حسابداري شرح قلم</th>';
                $return .= '<th>اقلام سند حسابداري شماره پيگيري</th>';
                $return .= '<th>اقلام سند حسابداري تاريخ پيگيري</th>';
                $return .= '<th>IssueEntityName</th>';
                $return .= '<th>IssueEntityRef</th>';
                $return .= '</tr>';
                $return .= '</head>';
            } elseif ($type == 'airplus') {
                $return .= '<head>';
                $return .= '<tr>';
                $return .= '<th>نوع سند</th>';
                $return .= '<th>شماره سند</th>';
                $return .= '<th>تاریخ سند</th>';
                $return .= '<th>کد معین</th>';
                $return .= '<th>کد تفصیل یک</th>';
                $return .= '<th>کد تفصیل دو</th>';
                $return .= '<th>مبلغ بدهکار</th>';
                $return .= '<th>مبلغ بستانکار</th>';
                $return .= '<th>شرح سند</th>';
                $return .= '<th>ارجاع</th>';
                $return .= '</tr>';
                $return .= '</head>';
            } else {
                $return .= '<head>';
                $return .= '<tr>';
                $return .= '<th>شماره سند</th>';
                $return .= '<th>تاریخ</th>';
                $return .= '<th>کد معین</th>';
                $return .= '<th>عنوان معین</th>';
                $return .= '<th>کد تفصیل</th>';
                $return .= '<th>عنوان تفصیل</th>';
                $return .= '<th>کد تفصیل2</th>';
                $return .= '<th>عنوان تفصیل2</th>';
                $return .= '<th>بدهکار</th>';
                $return .= '<th>بستانکار</th>';
                $return .= '<th>شرح سند</th>';
                if (isset($document['balance'])) {
                    $return .= '<th>جمع بدهکار سند</th>';
                    $return .= '<th>جمع بستانکار سند</th>';
                }
                $return .= '</tr>';
                $return .= '</head>';
            }
        }

        return $return;
    }

    public static function uploadDirectoryToS3($localPath, $s3Path = '')
    {
        $items = scandir($localPath); // گرفتن لیست فایل‌ها و فولدرهای داخل دایرکتوری

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue; // از پوشه‌های "." و ".." عبور می‌کنیم
            }

            $itemLocalPath = $localPath . '/' . $item; // مسیر کامل آیتم محلی
            $itemS3Path = $s3Path . '/' . $item; // مسیر آیتم در S3

            if (is_dir($itemLocalPath)) {
                // اگر آیتم یک فولدر باشد، دوباره به صورت بازگشتی فولدر را پیمایش می‌کنیم

                TerminalController::uploadDirectoryToS3($itemLocalPath, $itemS3Path);
            } elseif (is_file($itemLocalPath)) {
                // اگر آیتم یک فایل باشد، آن را به S3 منتقل می‌کنیم
                Storage::disk('storage-2')->put($itemS3Path, file_get_contents($itemLocalPath));
                echo 'Uploaded: ' . $itemS3Path . "\n"; // نمایش مسیر فایل منتقل‌شده (اختیاری)
            }
        }
    }

    public static function zipDirectory($source, $destination)
    {
        // بررسی می‌کنیم که آیا کلاس ZipArchive وجود دارد
        if (! extension_loaded('zip') || ! file_exists($source)) {
            return false;
        }

        $zip = new \ZipArchive;

        if (! $zip->open($destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
            return false;
        }

        $source = realpath($source);

        if (is_dir($source)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $name => $file) {
                // از فولدرهای "." و ".." عبور می‌کنیم
                if (! $file->isDir()) {
                    // گرفتن مسیر فایل در سیستم و مسیر نسبی در ZIP
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($source) + 1);

                    // اضافه کردن فایل به آرشیو ZIP
                    $zip->addFile($filePath, $relativePath);
                }
            }
        } else {
            // در صورتی که یک فایل باشد (نه فولدر)
            $zip->addFile($source, basename($source));
        }

        // بستن فایل ZIP
        $zip->close();

        return true;
    }

    public static function downloadZippedUploads($path)
    {
        $localDirectory = storage_path($path); // مسیر دایرکتوری محلی
        $zipFilePath = storage_path($path . '.zip'); // مسیر فایل ZIP نهایی

        // فشرده‌سازی دایرکتوری
        if (TerminalController::zipDirectory($localDirectory, $zipFilePath)) {
            // ارائه فایل برای دانلود
            return Response::download($zipFilePath)->deleteFileAfterSend(true);
        } else {
            return response()->json(['error' => 'Failed to create ZIP file.'], 400);
        }
    }
}
