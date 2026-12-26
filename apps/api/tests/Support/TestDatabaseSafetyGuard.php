<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Preflight keselamatan database untuk test yang memakai trait RefreshDatabase.
 *
 * Dipanggil dari Tests\TestCase::setUpTraits() SEBELUM parent::setUpTraits(),
 * sehingga migration/refresh/rollback/truncate/DDL RefreshDatabase tidak pernah
 * dijalankan bila target database tidak aman.
 *
 * Aturan (fail closed — satu kondisi gagal = test dihentikan):
 *  - APP_ENV harus 'testing';
 *  - database.default & database.connections.mysql.driver harus 'mysql';
 *  - database.connections.mysql.database harus PERSIS 'rt_rw_digital_test'
 *    (database development 'rt_rw_digital' dilarang; tidak ada fallback);
 *  - database.connections.mysql.url (DB_URL) harus kosong;
 *  - koneksi aktual: driver 'mysql' dan SELECT DATABASE() = 'rt_rw_digital_test'.
 *
 * Pesan kegagalan tidak pernah memuat username, password, APP_KEY, URL, atau secret.
 */
final class TestDatabaseSafetyGuard
{
    public const EXPECTED_ENVIRONMENT = 'testing';

    public const EXPECTED_CONNECTION = 'mysql';

    public const EXPECTED_DATABASE = 'rt_rw_digital_test';

    public const DEVELOPMENT_DATABASE = 'rt_rw_digital';

    /**
     * Validasi konfigurasi database (tanpa membuka koneksi database).
     *
     * @param  array<string, mixed>  $databaseConfig  hasil config('database')
     *
     * @throws RuntimeException
     */
    public static function assertConfigurationIsSafe(array $databaseConfig, string $environment): void
    {
        $failures = [];

        if ($environment !== self::EXPECTED_ENVIRONMENT) {
            $failures[] = sprintf("APP_ENV harus '%s' (aktual: '%s')", self::EXPECTED_ENVIRONMENT, $environment);
        }

        $default = $databaseConfig['default'] ?? null;
        if ($default !== self::EXPECTED_CONNECTION) {
            $failures[] = sprintf("database.default harus '%s' (aktual: '%s')", self::EXPECTED_CONNECTION, is_scalar($default) ? (string) $default : 'null');
        }

        $mysql = $databaseConfig['connections']['mysql'] ?? [];
        if (! is_array($mysql)) {
            $mysql = [];
        }

        $driver = $mysql['driver'] ?? null;
        if ($driver !== self::EXPECTED_CONNECTION) {
            $failures[] = sprintf("database.connections.mysql.driver harus '%s' (aktual: '%s')", self::EXPECTED_CONNECTION, is_scalar($driver) ? (string) $driver : 'null');
        }

        $database = $mysql['database'] ?? null;
        if ($database === self::DEVELOPMENT_DATABASE) {
            $failures[] = "database target '".self::DEVELOPMENT_DATABASE."' adalah database DEVELOPMENT — DILARANG untuk test (tidak ada fallback otomatis)";
        } elseif ($database !== self::EXPECTED_DATABASE) {
            $failures[] = sprintf("database.connections.mysql.database harus persis '%s' (aktual: '%s')", self::EXPECTED_DATABASE, is_scalar($database) ? (string) $database : 'null');
        }

        $url = $mysql['url'] ?? null;
        if ($url !== null && $url !== '') {
            // Nilai URL tidak pernah ditampilkan (bisa memuat credential).
            $failures[] = 'database.connections.mysql.url (DB_URL) harus kosong — URL koneksi tidak boleh mengganti target database test';
        }

        if ($failures !== []) {
            throw new RuntimeException(self::failureMessage($failures));
        }
    }

    /**
     * Validasi hasil koneksi aktual (bukan sekadar nilai konfigurasi).
     *
     * @throws RuntimeException
     */
    public static function assertActualConnectionIsSafe(string $driver, string $actualDatabase): void
    {
        $failures = [];

        if ($driver !== self::EXPECTED_CONNECTION) {
            $failures[] = sprintf("driver koneksi aktual harus '%s' (aktual: '%s')", self::EXPECTED_CONNECTION, $driver);
        }

        if ($actualDatabase === '') {
            $failures[] = 'database aktif (SELECT DATABASE()) kosong / tidak dapat diverifikasi';
        } elseif ($actualDatabase === self::DEVELOPMENT_DATABASE) {
            $failures[] = "database aktif (SELECT DATABASE()) adalah database DEVELOPMENT '".self::DEVELOPMENT_DATABASE."' — DILARANG untuk test";
        } elseif ($actualDatabase !== self::EXPECTED_DATABASE) {
            $failures[] = sprintf("database aktif (SELECT DATABASE()) harus '%s' (aktual: '%s')", self::EXPECTED_DATABASE, $actualDatabase);
        }

        if ($failures !== []) {
            throw new RuntimeException(self::failureMessage($failures));
        }
    }

    /**
     * @param  list<string>  $failures
     */
    public static function failureMessage(array $failures): string
    {
        return 'PREFLIGHT DATABASE SAFETY GAGAL — test dihentikan demi keselamatan database (tidak ada migration/refresh/DDL dijalankan): '.implode('; ', $failures).'.';
    }
}
