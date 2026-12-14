<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * کلید خارجی (FK) واقعی برای جدول‌های کش پرواز.
 *
 * داخلی:
 *   ota_cache_fares.flight_id      → ota_cache_flights.id   (حذف پرواز ⇒ حذف کلاس‌هایش)
 *   ota_cache_sync_runs.slot_id    → ota_cache_slots.id     (حذف slot ⇒ slot_id لاگ null می‌شود، خود لاگ می‌ماند)
 *
 * به جدول‌های موجود (application_interface، airports، airlines):
 *   نوع ستون id در دیتابیس‌های واقعی یکسان نیست (خطای 3780 در MySQL)، پس این مایگریشن نوع واقعی id مرجع را از
 *   information_schema می‌خواند و ستون‌های ما را قبل از FK با همان نوع یکی می‌کند.
 *   حذف حساب (application_interface) ⇒ کش آن حساب هم پاک می‌شود؛ airports/airlines: حذف ممنوع (airline_id: null).
 *
 * ردیف‌های یتیم (اشاره به id ناموجود) قبل از FK پاک می‌شوند؛ این‌ها فقط کش‌اند و دوباره ساخته می‌شوند.
 * فقط MySQL/MariaDB؛ روی بقیه‌ی درایورها (مثلاً SQLite تست) بدون اثر است.
 *
 * اجرای دستی: php artisan migrate --path=app/Services/OTA/Cache/Database/migrations
 */
return new class extends Migration
{
    /** [جدول ما, ستون ما, جدول مرجع, nullable, onDelete, نام FK] */
    private const EXTERNAL = [
        ['ota_cache_slots', 'application_interface_id', 'application_interface', false, 'cascade', 'fk_ota_slots_account'],
        ['ota_cache_slots', 'origin_airport_id', 'airports', false, 'restrict', 'fk_ota_slots_origin'],
        ['ota_cache_slots', 'destination_airport_id', 'airports', false, 'restrict', 'fk_ota_slots_dest'],
        ['ota_cache_flights', 'application_interface_id', 'application_interface', false, 'cascade', 'fk_ota_flights_account'],
        ['ota_cache_flights', 'origin_airport_id', 'airports', false, 'restrict', 'fk_ota_flights_origin'],
        ['ota_cache_flights', 'destination_airport_id', 'airports', false, 'restrict', 'fk_ota_flights_dest'],
        ['ota_cache_flights', 'airline_id', 'airlines', true, 'set null', 'fk_ota_flights_airline'],
        ['ota_cache_sync_runs', 'application_interface_id', 'application_interface', false, 'cascade', 'fk_ota_runs_account'],
        ['ota_cache_route_stats', 'origin_airport_id', 'airports', false, 'restrict', 'fk_ota_stats_origin'],
        ['ota_cache_route_stats', 'destination_airport_id', 'airports', false, 'restrict', 'fk_ota_stats_dest'],
    ];

    public function up(): void
    {
        if (! $this->isMySql()) {
            return;
        }

        // --- داخلی ---
        $this->cleanOrphans('ota_cache_fares', 'flight_id', 'ota_cache_flights', false);
        $this->cleanOrphans('ota_cache_sync_runs', 'slot_id', 'ota_cache_slots', true);

        Schema::table('ota_cache_fares', function (Blueprint $table) {
            $table->foreign('flight_id', 'fk_ota_fares_flight')->references('id')->on('ota_cache_flights')->cascadeOnDelete();
        });
        Schema::table('ota_cache_sync_runs', function (Blueprint $table) {
            $table->foreign('slot_id', 'fk_ota_runs_slot')->references('id')->on('ota_cache_slots')->nullOnDelete();
        });

        // --- خارجی ---
        foreach (self::EXTERNAL as [$table, $column, $parent, $nullable, $onDelete, $name]) {
            if (! Schema::hasTable($parent)) {
                continue; // جدول مرجع در این دیتابیس نیست؛ FK گذاشته نمی‌شود
            }

            $this->cleanOrphans($table, $column, $parent, $nullable);

            $type = $this->idType($parent);
            DB::statement(sprintf('ALTER TABLE `%s` MODIFY `%s` %s %s', $table, $column, $type, $nullable ? 'NULL' : 'NOT NULL'));

            $sql = sprintf(
                'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (`%s`) REFERENCES `%s` (`id`) ON DELETE %s',
                $table, $name, $column, $parent, strtoupper($onDelete)
            );
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        if (! $this->isMySql()) {
            return;
        }

        foreach (self::EXTERNAL as [$table, , , , , $name]) {
            $this->dropForeignIfExists($table, $name);
        }
        $this->dropForeignIfExists('ota_cache_fares', 'fk_ota_fares_flight');
        $this->dropForeignIfExists('ota_cache_sync_runs', 'fk_ota_runs_slot');
    }

    private function isMySql(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** نوع دقیق ستون id جدول مرجع، مثل «bigint unsigned» یا «int» (برای هم‌نوع کردن ستون FK) */
    private function idType(string $parent): string
    {
        $row = DB::selectOne(
            'SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$parent, 'id']
        );

        if ($row === null) {
            throw new RuntimeException("ستون id در جدول {$parent} پیدا نشد؛ FK ساخته نمی‌شود.");
        }

        return (string) $row->t;
    }

    private function cleanOrphans(string $table, string $column, string $parent, bool $nullable): void
    {
        if (! Schema::hasTable($parent)) {
            return;
        }

        $sql = "SELECT COUNT(*) AS c FROM `{$table}` t LEFT JOIN `{$parent}` p ON p.id = t.`{$column}` WHERE t.`{$column}` IS NOT NULL AND p.id IS NULL";
        if ((int) DB::selectOne($sql)->c === 0) {
            return;
        }

        if ($nullable) {
            DB::statement("UPDATE `{$table}` t LEFT JOIN `{$parent}` p ON p.id = t.`{$column}` SET t.`{$column}` = NULL WHERE t.`{$column}` IS NOT NULL AND p.id IS NULL");
        } else {
            DB::statement("DELETE t FROM `{$table}` t LEFT JOIN `{$parent}` p ON p.id = t.`{$column}` WHERE p.id IS NULL");
        }
    }

    private function dropForeignIfExists(string $table, string $name): void
    {
        $exists = DB::selectOne(
            'SELECT COUNT(*) AS c FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$table, $name, 'FOREIGN KEY']
        );
        if ((int) $exists->c > 0) {
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$name}`");
        }
    }
};
