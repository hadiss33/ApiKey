<?php

namespace App\Services\OTA\Flights\Domain\Enums;

/**
 * مقادیر شمارشی رده سنی مسافر (Passenger Type)
 */
enum PassengerType: string
{
    /** مسافر بزرگسال */
    case ADULT = 'Adult';

    /** مسافر کودک */
    case CHILD = 'Child';

    /** مسافر نوزاد */
    case INFANT = 'Infant';
}