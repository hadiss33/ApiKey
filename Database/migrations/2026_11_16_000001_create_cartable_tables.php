<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * جدول‌های سرویس کارتابل (جانشین میکروسرویس airplus-backend-cartable).
 * نام‌ها همان نام‌های airplus است تا انتقال داده ساده بماند؛ فقط organizations ← letter_organizations
 * چون ERP جدول organizations جداگانه‌ای دارد. با جدول‌های قدیمی cartable_* (cartable-license) تداخلی ندارد.
 * اجرای دستی: php artisan migrate --path=app/Services/Cartable/Database/migrations
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('letter_organizations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch')->index();
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('title');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('website')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('letter_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch')->index();
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('title', 100);
            $table->text('description')->nullable();
            $table->boolean('is_executable')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('letter_category_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('letter_categories')->cascadeOnDelete();
            $table->string('title_step', 100);
            $table->unsignedInteger('order')->default(1);
            $table->enum('receiver_type', ['operator', 'colleague', 'organization']);
            $table->unsignedBigInteger('receiver_id');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['category_id', 'order']);
        });

        Schema::create('letters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch');
            $table->string('subject', 200);
            $table->longText('body');
            $table->unsignedBigInteger('requester_id')->index();
            $table->foreignId('category_id')->constrained('letter_categories');
            $table->foreignId('origin_id')->nullable()->constrained('letter_organizations')->nullOnDelete();
            $table->foreignId('destination_id')->nullable()->constrained('letter_organizations')->nullOnDelete();
            // مقصد غیرسازمانی (آدرس/متن آزاد)؛ در airplus ذخیره نمی‌شد و فقط در پاسخ همان درخواست برمی‌گشت
            $table->string('destination_url', 500)->nullable();
            $table->unsignedBigInteger('current_step_id')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('ip', 45)->nullable();
            $table->string('browser', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['branch', 'status']);
        });

        Schema::create('letter_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('letter_id')->constrained('letters')->cascadeOnDelete();
            $table->foreignId('category_step_id')->nullable()->constrained('letter_category_steps')->nullOnDelete();
            $table->unsignedInteger('step')->default(1);
            $table->text('description')->nullable();
            $table->boolean('manual')->default(false);
            // مرحله‌ی دستی: مسئول مرحله؛ مرحله‌ی خودکار: کسی که تایید/رد کرد
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->string('ip', 45)->nullable();
            $table->string('browser', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['letter_id', 'step']);
        });

        Schema::table('letters', function (Blueprint $table) {
            $table->foreign('current_step_id')->references('id')->on('letter_steps')->nullOnDelete();
        });

        Schema::create('letter_carbon_copies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('letter_id')->constrained('letters')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->enum('receiver_type', ['operator', 'colleague', 'organization']);
            $table->unsignedBigInteger('receiver_id');
            $table->string('type', 100)->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('browser', 500)->nullable();
            $table->timestamps();
            $table->index(['receiver_type', 'receiver_id']);
        });

        Schema::create('letter_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('letter_id')->unique()->constrained('letters')->cascadeOnDelete();
            $table->unsignedBigInteger('operator_id');
            // در airplus ستون boolean بود و امتیاز ۰ تا ۵ را به ۰/۱ می‌برید
            $table->unsignedTinyInteger('score');
            $table->string('ip', 45)->nullable();
            $table->string('browser', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('letter_spam_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('origin_id')->constrained('letter_organizations')->cascadeOnDelete();
            $table->foreignId('destination_id')->constrained('letter_organizations')->cascadeOnDelete();
            $table->string('reason', 500)->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->unique(['origin_id', 'destination_id']);
        });
    }

    public function down(): void
    {
        Schema::table('letters', fn (Blueprint $table) => $table->dropForeign(['current_step_id']));

        foreach (['letter_spam_blocks', 'letter_feedback', 'letter_carbon_copies', 'letter_steps', 'letters', 'letter_category_steps', 'letter_categories', 'letter_organizations'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
