<?php

/*
 * پیش‌فرض‌های امن ماژول کش پرواز (OTA/Cache). تنظیمات واقعی در config/ota_cache.php پروژه است و روی این ادغام می‌شود
 * (آرایه‌های انجمنی عمیق، آرایه‌های لیستی مثل tiers کامل جایگزین). عمداً هیچ env() در ماژول نیست.
 *
 * کش فقط برای «نمایش» است؛ لاک/رزرو/استرداد همیشه زنده به تأمین‌کننده می‌روند.
 */
return [
    // اتصال Redis جدا (config/database.php → redis.ota_cache)؛ پاسخ خام تأمین‌کننده‌ها فقط آنجاست
    'redis_connection' => 'ota_cache',

    // صف جاب‌های به‌روزرسانی و کشف (فعلاً snailJob، تصمیم کاربر)
    'queue' => 'snailJob',

    // پهنای کش (روز از امروز)
    'horizon_days' => 120,

    // تقویم کمترین قیمت: سقف سن داده = سقف کهنگی جستجو (tiers × ceiling_ratio) ولی نه کمتر از این دقیقه
    'min_price_min_age_minutes' => 60,
    'min_price_grace_minutes' => 30, // مهلت تأخیر صف روی سقف بالا

    // روز بی‌داده‌ی تقویم همان لحظه از تأمین‌کننده گرفته شود (هم‌زمان، تا سقف زمان)
    'calendar_live' => [
        'enabled' => false,
        'max_seconds' => 8,     // بعد از این دسته‌ی تازه شروع نمی‌شود؛ بقیه به درخواست بعدی/ورکر می‌ماند
        'concurrency' => 20,    // درخواست هم‌زمان در هر دسته
        'timeout' => 8,         // سقف هر درخواست
    ],

    // پله‌ها: [از روز، تا روز، فاصله‌ی پیش‌فرض به دقیقه]
    'tiers' => [
        [0, 1, 3],
        [2, 3, 10],
        [4, 7, 30],
        [8, 30, 120],
        [31, 60, 360],
        [61, 120, 720],
    ],

    'factors' => [
        // [حداقل تعداد جستجوی ۲۴ ساعت، ضریب] به ترتیب صعودی
        'demand' => [[0, 3.0], [1, 1.0], [6, 0.7], [21, 0.5]],
        'scarce_seats' => 3,     // کمترین صندلی کلاس باز ≤ این ⇒ ضریب scarce
        'scarce' => 0.5,
        'no_open' => 2.0,        // هیچ کلاس بازی نیست
        'unchanged_step' => 0.5, // هر بار بی‌تغییر پیاپی: ×(1 + 0.5n)
        'unchanged_max' => 3.0,
        'night_from' => 0,       // ساعت تهران
        'night_to' => 6,
        'night' => 2.0,
        'floor_ratio' => 0.5,    // کف = پیش‌فرض × 0.5 و حداقل floor_min دقیقه
        'floor_min' => 2,
        'ceiling_ratio' => 4.0,  // سقف = پیش‌فرض × 4 و حداکثر ceiling_max دقیقه
        'ceiling_max' => 1440,
    ],

    // کمتر از این مانده به آخرین پرواز slot، دیگر تازه نمی‌شود
    'stop_before_departure_minutes' => 120,

    // slot برداشته‌شده تا این مدت «اجاره» است؛ اگر جاب بمیرد، خودش دوباره سررسید می‌شود
    'warm_max_slots' => 1000,    // دستور start: حداکثر slot پرشده در هر حساب (باقی را dispatcher معمولی پر می‌کند)
    'warm_chunk' => 20,          // slot در هر جاب start
    'warm_lease_minutes' => 90,  // اجاره‌ی slotهای start تا نوبتشان در صف برسد
    'lease_minutes' => 5,

    // ۵ خطای پیاپی ⇒ حساب ۳۰ دقیقه کنار؛ در این مدت جستجو زنده
    'breaker' => ['failures' => 5, 'minutes' => 30],

    // اگر کشف حساب در این بازه موفق بوده و slotی برای مسیر/روز نیست ⇒ پرواز ندارد (بدون درخواست زنده)
    'discovery_fresh_hours' => 36,

    'retention' => [
        'sync_runs_days' => 3,
        'route_stats_days' => 365,
    ],

    'suppliers' => [
        'nira' => [
            'enabled' => false,
            'daily_budget' => 8000,     // کل درخواست‌های هر حساب در روز (کشف + AvailabilityFare + FareJS)
            'per_minute' => 20,         // حداکثر slot برداشته‌شده در هر دقیقه برای هر حساب
            'timeout' => 20,            // ثانیه
            'discovery_timeout' => 120, // ثانیه؛ NRSCWS Flights سنگین است (سرویس بیرونی ۱۳۰)
            'discovery_chunk_days' => 30, // کشف تکه‌تکه‌ی بازه‌ی horizon
            'fare_concurrency' => 4,    // FareJS هم‌زمان در هر slot
            'fare_refresh_hours' => 24, // FareJS کلاس بی‌تغییر حداقل روزی یک بار تازه می‌شود
        ],
        'sepehr' => [
            'enabled' => false,
            'daily_budget' => 8000,
            'per_minute' => 20,
            'timeout' => 20,
            'horizon_days' => 45,       // کشف از flight_active_route؛ پهنای کمتر از horizon_days کل (slot کمتر، بودجه‌ی کمتر)
            'warm_cost_per_slot' => 1,  // هر slot فقط یک درخواست
            'version' => 12,            // 18 = جستجو و کش با Availability V18 (Providers/Sepehr/V2)
            'flight_source' => 'All',   // V18: All | OwnedFlight | ThirdPartyFlight (All = همان پوشش V12 با پروازهای وب‌سرویسی)
            'bulk' => true,             // V18: دریافت یک‌جا با GetAvailableOneWayFlights
            // بازه‌های کوچک‌تر = پاسخ و حافظه‌ی کمتر در هر جاب [از روز، تا روز، هر چند دقیقه]
            'bulk_windows' => [[0, 0, 8], [1, 1, 8], [2, 3, 30], [4, 7, 30], [8, 14, 360], [15, 21, 360], [22, 30, 360], [31, 45, 360]],
            'bulk_timeout' => 90,
            'bulk_max_pages' => 50,
        ],
        // چارتر خودمان، از طریق واسط AirPlusApi (مثل تأمین‌کننده‌ی بیرونی)
        'airplus' => [
            'enabled' => false,
            'daily_budget' => 0,        // سرویس خودمان: بدون سقف
            'horizon_days' => 45,
            'max_age_minutes' => 5,     // جستجو داده‌ی کهنه‌تر از این را از کش نمی‌گیرد (ظرفیت فروش خودمان زود عوض می‌شود)
            'variants' => ['passenger', 'colleague', 'internal'], // گروه‌هایی که ورکر از پیش پر می‌کند
            'bulk_windows' => [[0, 7, 10], [8, 45, 30]], // [از روز، تا روز، هر چند دقیقه]
        ],
        'ravis' => [
            'enabled' => false,
            'daily_budget' => 8000,
            'per_minute' => 20,
            'timeout' => 30,
            'floor_minutes' => 5,       // کف فاصله‌ی به‌روزرسانی (دقیقه)
            'on_demand' => true,        // slot فقط با جستجوی کاربر؛ بدون جستجوی ۲۴ ساعت اخیر دیگر تازه نمی‌شود
            'warm_cost_per_slot' => 1,
        ],
    ],
];
