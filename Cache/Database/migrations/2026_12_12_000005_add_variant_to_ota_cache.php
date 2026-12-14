<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * variant = نسخه‌ی پاسخ یک (حساب، مسیر، تاریخ) وقتی خود تأمین‌کننده قیمت را بسته به نوع کاربر می‌دهد.
 * AirPlus (چارتر خودمان): passenger | colleague | internal | agent. بقیه‌ی تأمین‌کننده‌ها: رشته‌ی خالی.
 *
 * اجرای دستی: php artisan migrate --path=app/Services/OTA/Cache/Database/migrations
 */
return new class extends Migration
{
    public function up(): void
    {
        // ایندکس یکتای تازه اول ساخته می‌شود تا FK همیشه ایندکس داشته باشد
        Schema::table('ota_cache_slots', function (Blueprint $table) {
            $table->string('variant', 12)->default('');
            $table->unique(['application_interface_id', 'origin_airport_id', 'destination_airport_id', 'departure_date', 'variant'], 'uq_ota_slot_variant');
        });
        Schema::table('ota_cache_slots', fn (Blueprint $table) => $table->dropUnique('uq_ota_slot'));

        Schema::table('ota_cache_flights', function (Blueprint $table) {
            $table->string('variant', 12)->default('');
            $table->unique(['application_interface_id', 'flight_no', 'departure_at', 'origin_airport_id', 'destination_airport_id', 'variant'], 'uq_ota_flight_variant');
        });
        Schema::table('ota_cache_flights', fn (Blueprint $table) => $table->dropUnique('uq_ota_flight'));
    }

    public function down(): void
    {
        Schema::table('ota_cache_slots', function (Blueprint $table) {
            $table->unique(['application_interface_id', 'origin_airport_id', 'destination_airport_id', 'departure_date'], 'uq_ota_slot');
            $table->dropUnique('uq_ota_slot_variant');
            $table->dropColumn('variant');
        });
        Schema::table('ota_cache_flights', function (Blueprint $table) {
            $table->unique(['application_interface_id', 'flight_no', 'departure_at', 'origin_airport_id', 'destination_airport_id'], 'uq_ota_flight');
            $table->dropUnique('uq_ota_flight_variant');
            $table->dropColumn('variant');
        });
    }
};
