<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\TestDatabaseSafetyGuard;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    /**
     * Boot the testing helper traits.
     *
     * PREFLIGHT DATABASE SAFETY dijalankan SEBELUM parent::setUpTraits(),
     * sehingga trait seperti RefreshDatabase TIDAK pernah sempat menjalankan
     * migration/refresh/rollback/truncate/DDL apa pun bila target database
     * tidak aman. Perlindungan bersifat fail closed (lihat TestDatabaseSafetyGuard).
     *
     * @return array
     */
    protected function setUpTraits()
    {
        $uses = $this->traitsUsedByTest ?? class_uses_recursive(static::class);

        if (isset($uses[RefreshDatabase::class])) {
            $this->guardTestDatabaseBeforeRefresh();
        }

        return parent::setUpTraits();
    }

    /**
     * Preflight keselamatan database untuk test ber-RefreshDatabase:
     *  1. Validasi konfigurasi (APP_ENV=testing, default/driver mysql, database
     *     persis rt_rw_digital_test, DB_URL kosong) — tanpa membuka koneksi;
     *  2. Verifikasi koneksi aktual (driver + SELECT DATABASE()) sebelum trait boot.
     *
     * @throws RuntimeException
     */
    private function guardTestDatabaseBeforeRefresh(): void
    {
        TestDatabaseSafetyGuard::assertConfigurationIsSafe(
            (array) config('database'),
            app()->environment(),
        );

        try {
            $connection = DB::connection('mysql');
            $driver = $connection->getDriverName();

            $actualDatabase = '';
            if ($driver === TestDatabaseSafetyGuard::EXPECTED_CONNECTION) {
                $actualDatabase = (string) ($connection->selectOne('SELECT DATABASE() AS db')->db ?? '');
            }
        } catch (Throwable) {
            // Pesan exception asli tidak diteruskan agar tidak membocorkan credential.
            throw new RuntimeException(TestDatabaseSafetyGuard::failureMessage([
                'koneksi MySQL untuk verifikasi database aktif tidak dapat dibuka atau diverifikasi',
            ]));
        }

        TestDatabaseSafetyGuard::assertActualConnectionIsSafe($driver, $actualDatabase);
    }
}
