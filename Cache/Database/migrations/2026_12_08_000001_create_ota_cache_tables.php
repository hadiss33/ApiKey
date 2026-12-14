<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * جدول‌های کش پرواز (فقط برای نمایش جستجو):
 *   ota_cache_slots        → یک ردیف برای هر (حساب، مبدأ، مقصد، تاریخ): کلید Redis پاسخ خام + وضعیت زمان‌بندی
 *   ota_cache_flights      → پرواز تجزیه‌شده (تقویم کمترین قیمت، آمار، تشخیص تغییر)
 *   ota_cache_fares        → کلاس تجزیه‌شده‌ی هر پرواز
 *   ota_cache_sync_runs    → هر اجرای کشف/به‌روزرسانی (۳ روز)
 *   ota_cache_route_stats  → آمار روزانه‌ی (مسیر، تاریخ پرواز، روز ثبت) (۱ سال)
 *
 * پاسخ خام تأمین‌کننده عمداً در MySQL نیست (فقط در Redis، connection ota_cache)؛ نبودنش = جستجوی زنده و پر شدن دوباره.
 * عمداً FK به جدول‌های موجود (application_interface، airports، airlines) نیست: نوع ستون id در دیتابیس‌های واقعی یکسان نیست
 * (خطای 3780) و حذف داده‌ی کش با پاکسازی شبانه‌ی صریح انجام می‌شود (بدون cascade).
 *
 * اجرای دستی: php artisan migrate --path=app/Services/OTA/Cache/Database/migrations
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ota_cache_slots', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedSmallInteger('application_interface_id');
            $table->unsignedBigInteger('origin_airport_id');
            $table->unsignedBigInteger('destination_airport_id');
            $table->date('departure_date');
            $table->string('redis_key', 191)->nullable();
            $table->char('hash', 32)->nullable();
            $table->dateTime('fetched_at')->nullable();
            $table->dateTime('next_due_at')->nullable();
            $table->unsignedSmallInteger('unchanged_count')->default(0);
            $table->unsignedTinyInteger('min_seats')->nullable();
            $table->boolean('has_open')->default(false);
            $table->unsignedSmallInteger('flight_count')->default(0);
            $table->timestamps();

            $table->unique(['application_interface_id', 'origin_airport_id', 'destination_airport_id', 'departure_date'], 'uq_ota_slot');
            $table->index(['application_interface_id', 'next_due_at'], 'idx_ota_slot_due');
            $table->index(['origin_airport_id', 'destination_airport_id', 'departure_date'], 'idx_ota_slot_route');
            $table->index('departure_date', 'idx_ota_slot_date');
        });

        Schema::create('ota_cache_flights', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedSmallInteger('application_interface_id');
            $table->unsignedBigInteger('origin_airport_id');
            $table->unsignedBigInteger('destination_airport_id');
            $table->date('departure_date');
            $table->dateTime('departure_at');
            $table->string('flight_no', 16);
            $table->unsignedBigInteger('airline_id')->nullable();
            $table->boolean('is_open')->default(true);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('closed_at')->nullable();

            $table->unique(
                ['application_interface_id', 'flight_no', 'departure_at', 'origin_airport_id', 'destination_airport_id'],
                'uq_ota_flight'
            );
            $table->index(['origin_airport_id', 'destination_airport_id', 'departure_date'], 'idx_ota_flight_route');
            $table->index('departure_date', 'idx_ota_flight_date');
        });

        Schema::create('ota_cache_fares', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('flight_id');
            $table->string('class_code', 8);
            $table->string('cap_raw', 8)->nullable();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->string('status', 12); // open | full | cancelled
            $table->bigInteger('availability_price')->nullable(); // Price جستجوی نیرا (برای تشخیص تغییر)
            $table->bigInteger('adult_payable')->nullable();      // ریال
            $table->bigInteger('child_payable')->nullable();
            $table->bigInteger('infant_payable')->nullable();
            $table->dateTime('fare_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['flight_id', 'class_code'], 'uq_ota_fare');
        });

        Schema::create('ota_cache_sync_runs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedSmallInteger('application_interface_id');
            $table->string('kind', 16); // discover | refresh | live
            $table->unsignedBigInteger('slot_id')->nullable();
            $table->unsignedSmallInteger('requests')->default(0);
            $table->boolean('ok');
            $table->string('error', 500)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->dateTime('created_at')->useCurrent();

            $table->index(['application_interface_id', 'kind', 'created_at'], 'idx_ota_run_account');
            $table->index('created_at', 'idx_ota_run_created');
        });

        Schema::create('ota_cache_route_stats', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('origin_airport_id');
            $table->unsignedBigInteger('destination_airport_id');
            $table->date('departure_date');
            $table->date('stat_date');
            $table->unsignedInteger('searches')->default(0);
            $table->unsignedSmallInteger('flights')->default(0);
            $table->bigInteger('min_price')->nullable();
            $table->bigInteger('max_price')->nullable();
            $table->bigInteger('avg_price')->nullable();
            $table->unsignedInteger('price_changes')->default(0);
            $table->unsignedInteger('seats_start')->nullable();
            $table->unsignedInteger('seats_end')->nullable();
            $table->dateTime('first_full_at')->nullable();

            $table->unique(['origin_airport_id', 'destination_airport_id', 'departure_date', 'stat_date'], 'uq_ota_route_stat');
            $table->index('stat_date', 'idx_ota_route_stat_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ota_cache_route_stats');
        Schema::dropIfExists('ota_cache_sync_runs');
        Schema::dropIfExists('ota_cache_fares');
        Schema::dropIfExists('ota_cache_flights');
        Schema::dropIfExists('ota_cache_slots');
    }
};
