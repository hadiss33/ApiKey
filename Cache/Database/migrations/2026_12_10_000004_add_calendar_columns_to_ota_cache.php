<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * ستون‌هایی که تقویم کمترین قیمت لازم دارد تا همان محاسبه‌ی جستجو (BaseService::checkSearchFlightItem) را بدون ساختن
 * دوباره‌ی پروازها انجام دهد:
 *   ota_cache_flights.flight_type   Charter | WebService | System  (دسته‌ی روکش)
 *   ota_cache_fares.adult_total     نرخ کل بزرگسال (روکش روی این می‌نشیند)
 *   ota_cache_fares.commission_pct  درصد کمیسیون
 *   ota_cache_fares.restricted      فقط تلفنی/تور/رفت‌وبرگشت (کانال فروش نمی‌بیند)
 *
 * اجرای دستی: php artisan migrate --path=app/Services/OTA/Cache/Database/migrations
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ota_cache_flights', function (Blueprint $table) {
            $table->string('flight_type', 12)->nullable();
        });
        Schema::table('ota_cache_fares', function (Blueprint $table) {
            $table->bigInteger('adult_total')->nullable();
            $table->unsignedSmallInteger('commission_pct')->default(0);
            $table->boolean('restricted')->default(false);
        });

        // دریافت یک‌جا slot بدون تغییر را دوباره نمی‌نویسد؛ با پاک شدن hash ستون‌های تازه در دور بعد پر می‌شوند
        DB::table('ota_cache_slots')->update(['hash' => null]);
    }

    public function down(): void
    {
        Schema::table('ota_cache_flights', function (Blueprint $table) {
            $table->dropColumn('flight_type');
        });
        Schema::table('ota_cache_fares', function (Blueprint $table) {
            $table->dropColumn(['adult_total', 'commission_pct', 'restricted']);
        });
    }
};
