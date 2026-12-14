<?php

namespace App\Services\OTA\Flights\Domain\Enums;

/**
 * انواع پرواز (Flight Type Enum)
 * تعریف انواع پرواز موجود در سیستم جهت تمایز در محاسبات قیمت و قوانین.
 */
enum FlightType: string
{
    case Charter = 'Charter';
    case Nira = 'Nira';
    case WebService = 'WebService';

}
