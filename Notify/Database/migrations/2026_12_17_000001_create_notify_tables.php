<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * php artisan migrate --path=app/Services/Notify/Database/migrations
 */
return new class extends Migration
{

    public function up(): void
    {

        Schema::create('notify_type', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64);                             // نام متد در NotifyReports: referenceReport
            $table->string('title', 128);
            $table->string('channels', 32)->default('bale,telegram,sms'); // کانال‌های مجاز برای انتخاب اپراتور
            $table->string('operator_group', 64)->nullable();       // operators.group؛ null = همه
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('notify_param', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notify_type_id')->constrained('notify_type')->cascadeOnDelete();
            $table->string('type', 8);                              // integer | string | boolean
            $table->string('key', 48);
            $table->string('value', 191);
            $table->unique(['notify_type_id', 'key']);
        });

        Schema::create('notify_schedule', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notify_type_id')->constrained('notify_type')->cascadeOnDelete();
            $table->unsignedBigInteger('operator_id')->nullable();  // null = زمان پیش‌فرض گزارش
            $table->unsignedInteger('tenant_id')->nullable();          // در ردیف پیش‌فرض null
            $table->unsignedTinyInteger('period');                  // بیت‌مسک روزها: شنبه=۱ ... جمعه=۶۴
            $table->string('at_time', 5);                           // HH:MM تهران
            $table->string('platform', 32);                         // اولویت کانال‌ها: bale,sms,telegram
            $table->boolean('is_active')->default(true);
            $table->string('last_run_on', 10)->nullable();          // Y-m-d
            $table->timestamps();
            $table->unique(['notify_type_id', 'operator_id', 'tenant_id'], 'notify_schedule_unique');
            $table->index(['is_active', 'at_time'], 'notify_schedule_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notify_schedule');
        Schema::dropIfExists('notify_param');
        Schema::dropIfExists('notify_type');
    }
};
