<?php

/*
 * پیش‌فرض‌های ماژول MCP. مقدارهای پروژه در config/mcp.php؛ متدها و محدودیت‌ها در McpTools.php است.
 */
return [
    'enabled' => false,

    'token_ttl_days' => 90,
    'max_tokens_per_operator' => 5,
    'requests_per_minute' => 60,
    'bad_token_per_10_minutes' => 20,
    'max_body_bytes' => 65536,
    'max_items' => 20,
    'max_result_chars' => 20000,

    // گفتگوی سایت (POST api/b2c/v1/assistant/chat)
    'assistant' => [
        'enabled' => false,
        'model' => 'irnoti-gemini-2.5-flash-lite',
        'timeout' => 25,        // هر تماس با مدل
        'max_seconds' => 45,    // کل گفتگو
        'max_steps' => 3,       // تعداد ابزار در هر پیام
        'max_tokens' => 700,
        'max_concurrent' => 2,  // php-fpm فقط چند کارگر دارد
    ],

    // سرویس آب‌وهوا. خاموش تا وقتی دسترسی سرور به api.met.no مشخص شود
    'weather' => [
        'enabled' => false,
        'url' => 'https://api.met.no/weatherapi/locationforecast/2.0/compact',
        // شرط MET Norway؛ خالی = نام برنامه و APP_URL
        'user_agent' => null,
        'timeout' => 5,
    ],
];
