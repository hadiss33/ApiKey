<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ستون‌های هوشمندی زمان‌بندی کش روی دو جدول مسیر فعال موجود (ستون‌های قبلی دست نمی‌خورند):
 *   flight_active_route  (سپهر؛ پرکننده: GetActiveRoutes)
 *   airline_active_route (نیرا؛ پرکننده: کشف NRSCWS ماژول کش)
 *
 *   last_seen_at  آخرین باری که کشف این مسیر را برگرداند (مسیر دیده‌نشده slot تازه نمی‌گیرد)
 *   searches_7d   جستجوی ۷ روز اخیر مسیر (از ota_cache_route_stats؛ گرم شروع کردن slotهای تازه)
 *   empty_streak  تعداد پاسخ خالی پیاپی (مسیر «فعال روی کاغذ» ولی بی‌پرواز کند می‌شود)
 *   last_found_at آخرین باری که پرواز داشت
 *   cache_factor  ضریب دستی فاصله: 1 = عادی، 0.5 = دو برابر تندتر، 2 = کندتر، 0 = این مسیر کش نشود
 *
 * اجرای دستی: php artisan migrate --path=app/Services/OTA/Cache/Database/migrations
 */
return new class extends Migration
{
    private const TABLES = ['flight_active_route', 'airline_active_route'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'last_seen_at')) {
                    $table->dateTime('last_seen_at')->nullable();
                }
                if (! Schema::hasColumn($name, 'searches_7d')) {
                    $table->unsignedInteger('searches_7d')->default(0);
                }
                if (! Schema::hasColumn($name, 'empty_streak')) {
                    $table->unsignedSmallInteger('empty_streak')->default(0);
                }
                if (! Schema::hasColumn($name, 'last_found_at')) {
                    $table->dateTime('last_found_at')->nullable();
                }
                if (! Schema::hasColumn($name, 'cache_factor')) {
                    $table->decimal('cache_factor', 4, 2)->default(1.00);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($name) {
                foreach (['last_seen_at', 'searches_7d', 'empty_streak', 'last_found_at', 'cache_factor'] as $column) {
                    if (Schema::hasColumn($name, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
