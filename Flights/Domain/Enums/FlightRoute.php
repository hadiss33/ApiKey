<?php

namespace App\Services\OTA\Flights\Domain\Enums;

/**
 * مقادیر شمارشی مسیر پرواز (Flight Route Enum)
 * * این کلاس برای تعیین نوع مسیر پروازی (داخلی یا خارجی) استفاده می‌شود.
 * از این مقادیر در لایه دامنه برای اعمال قوانین متفاوت (مثل محاسبه مالیات، مارک‌آپ یا قوانین کنسلی) 
 * بر اساس داخلی یا بین‌المللی بودن پرواز استفاده می‌گردد.
 */
enum FlightRoute: string
{
    /**
     * پرواز داخلی (Domestic / Internal)
     * مبدا و مقصد پرواز در داخل یک کشور قرار دارد.
     */
    case Internal      = 'Internal';

    /**
     * پرواز خارجی یا بین‌المللی (International)
     * مبدا و مقصد پرواز در دو کشور متفاوت قرار دارد.
     */
    case International = 'International';
}