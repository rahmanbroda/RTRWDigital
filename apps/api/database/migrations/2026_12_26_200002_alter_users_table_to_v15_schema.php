<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1A.2.1 - menyesuaikan tabel `users` scaffold Laravel menjadi skema `users` v1.5.
 *
 * - Migration scaffold (0001_01_01_000000_create_users_table) TIDAK diubah karena
 *   sudah dijalankan pada database development; perubahan lewat migration baru ini.
 * - Tabel framework lain (password_reset_tokens, sessions, dst.) tidak disentuh.
 * - Guard fail-closed: bila tabel `users` berisi data, migrasi dihentikan karena
 *   kolom scaffold `name` tidak dapat dipetakan otomatis tanpa kehilangan data.
 * - Timestamp mengikuti MIGRATION_STRATEGY (section 4): created_at/updated_at
 *   nullable tanpa default DB (bentuk scaffold Laravel), konsisten dengan 1A.1.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->assertSafeToRun('upgrade');

        // 1) Lepas unique scaffold dan kolom scaffold `name` (tabel dijamin kosong).
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_unique');
            $table->dropColumn('name');
        });

        // 2) Sesuaikan tipe kolom scaffold ke skema v1.5.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->change();
            $table->dateTime('email_verified_at')->nullable()->change();
        });

        // 3) Tambahkan kolom v1.5 pada posisi final sesuai schema_mysql_v1.5.sql.
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('household_id')->nullable()->after('id');
            $table->string('username', 60)->nullable()->after('household_id');
            // Kolom identitas sensitif: ciphertext + HMAC blind index (algoritma di Phase 1B).
            $table->text('phone_ciphertext')->nullable()->after('username');
            $table->binary('phone_hmac', 32, true)->nullable()->after('phone_ciphertext');
            $table->string('account_status', 30)->default('pending')->after('password');
            $table->boolean('must_change_password')->default(false)->after('account_status');
            $table->dateTime('password_changed_at')->nullable()->after('must_change_password');
            $table->unsignedSmallInteger('failed_login_count')->default(0)->after('password_changed_at');
            $table->dateTime('locked_until')->nullable()->after('failed_login_count');
            $table->dateTime('last_login_at')->nullable()->after('locked_until');
            $table->unsignedBigInteger('created_by')->nullable()->after('remember_token');
            $table->timestamp('deleted_at')->nullable()->after('updated_at');
        });

        // 4) Unique index, index, dan foreign key sesuai schema v1.5.
        Schema::table('users', function (Blueprint $table) {
            $table->unique('household_id', 'uq_users_household');
            $table->unique('username', 'uq_users_username');
            $table->unique('phone_hmac', 'uq_users_phone_hmac');
            $table->unique('email', 'uq_users_email');
            $table->index('account_status', 'idx_users_status');

            $table->foreign('household_id', 'fk_users_household')
                ->references('id')->on('households')->restrictOnDelete();
            $table->foreign('created_by', 'fk_users_created_by')
                ->references('id')->on('users')->nullOnDelete();
        });

        // 5) CHECK constraint ditegakkan MySQL 8.0.16+.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `users` ADD CONSTRAINT `chk_users_status` CHECK (`account_status` IN ('pending','active','suspended','disabled'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->assertSafeToRun('rollback');

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `users` DROP CHECK `chk_users_status`');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('fk_users_created_by');
            $table->dropForeign('fk_users_household');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('uq_users_household');
            $table->dropUnique('uq_users_username');
            $table->dropUnique('uq_users_phone_hmac');
            $table->dropUnique('uq_users_email');
            $table->dropIndex('idx_users_status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'household_id',
                'username',
                'phone_ciphertext',
                'phone_hmac',
                'account_status',
                'must_change_password',
                'password_changed_at',
                'failed_login_count',
                'locked_until',
                'last_login_at',
                'created_by',
                'deleted_at',
            ]);
        });

        // Kembalikan bentuk scaffold (tabel dijamin kosong oleh assertSafeToRun).
        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 255)->nullable(false)->change();
            $table->timestamp('email_verified_at')->nullable()->change();
            $table->string('name')->after('id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('email', 'users_email_unique');
        });
    }

    /**
     * Guard fail-closed: tabel users harus kosong agar konversi aman tanpa
     * kehilangan data (kolom scaffold `name` tidak punya padanan di v1.5).
     */
    private function assertSafeToRun(string $direction): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('Migrasi users v1.5 hanya didukung di MySQL 8.0.16+ (ADR-0002).');
        }

        $count = (int) DB::table('users')->count();

        if ($count > 0) {
            throw new RuntimeException(
                "Migrasi users v1.5 ({$direction}) DIHENTIKAN: tabel `users` berisi {$count} baris yang tidak dapat "
                .'dipetakan secara aman dari/ke kolom scaffold `name`. Selesaikan data secara manual sebelum melanjutkan.'
            );
        }
    }
};
